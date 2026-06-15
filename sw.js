// sw.js - Service Worker (REVISED & FIXED)

// [IMPROVEMENT] ตั้งชื่อ Cache แยกตามประเภท และเปลี่ยนเวอร์ชั่นเป็น v3 เพื่อบังคับอัปเดต
const STATIC_CACHE_NAME = 'bsex-static-assets-v5'; // สำหรับ CSS, JS, Fonts
const DYNAMIC_CACHE_NAME = 'bsex-dynamic-content-v5'; // สำหรับหน้าเว็บ

const TRANSPARENT_IMAGE_RESPONSE = new Response(
  '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>',
  {
    status: 200,
    headers: {
      'Content-Type': 'image/svg+xml',
      'Cache-Control': 'no-store'
    }
  }
);

// รายการไฟล์พื้นฐานที่จำเป็น (App Shell)
const staticUrlsToCache = [
  '/', // หน้าแรก
  '/manifest.json', // ไฟล์ Manifest
  // เพิ่ม icon หรือไฟล์รูปภาพหลักที่นี่
  '/images/icons/icon-192x192.png',
  // ไฟล์ CSS และ JS จาก CDN
  'https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css',
  'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css',
  'https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js'
];

// 1. Install Event: แคชไฟล์ Static Assets เมื่อติดตั้ง
self.addEventListener('install', event => {
  console.log('[Service Worker] Installing...');
  event.waitUntil(
    caches.open(STATIC_CACHE_NAME)
      .then(cache => {
        console.log('[Service Worker] Caching App Shell...');
        // ใช้ { cache: 'reload' } เพื่อให้แน่ใจว่าดึงไฟล์ใหม่จากเน็ตเสมอตอนติดตั้ง
        const promises = staticUrlsToCache.map(url => {
            return cache.add(new Request(url, { cache: 'reload' }));
        });
        return Promise.all(promises);
      })
      // ให้ SW เวอร์ชันใหม่ทำงานทันที ไม่ต้องรอปิดทุกแท็บ (อัปเดต CSS/JS เห็นผลเร็ว)
      .then(() => self.skipWaiting())
  );
});

// 2. Activate Event: ลบ Cache เก่าที่ไม่ใช้แล้ว
self.addEventListener('activate', event => {
  console.log('[Service Worker] Activating...');
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.map(cacheName => {
          // ลบ cache ทั้งหมดที่ไม่ตรงกับชื่อ cache ปัจจุบัน
          if (cacheName !== STATIC_CACHE_NAME && cacheName !== DYNAMIC_CACHE_NAME) {
            console.log('[Service Worker] Removing old cache:', cacheName);
            return caches.delete(cacheName);
          }
        })
      );
    })
  );
  return self.clients.claim();
});


// 3. Fetch Event: จัดการ request ทั้งหมดด้วยกลยุทธ์ที่ถูกต้อง
self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);

  // ============================ FIX STARTS HERE ============================
  // ถ้าเป็น API request (มี /api/ ใน path) หรือเป็น request ที่ไม่ใช่ GET
  // ให้ไปที่ network โดยตรง และ "ห้าม" ทำอะไรกับ cache เด็ดขาด
  if (url.pathname.includes('/api/') || request.method !== 'GET') {
    // ใช้ return เพื่อจบการทำงานของ event listener นี้ทันที
    return event.respondWith(fetch(request));
  }
  // ============================= FIX ENDS HERE =============================

  // ไฟล์ที่ PHP สร้างแบบไดนามิก (เช่น CSS /css/style.php) ต้อง "network-first" เสมอ
  // ไม่งั้นกลยุทธ์ cache-first ด้านล่างจะค้างเวอร์ชันเก่าเวลาปรับธีม/CSS (มี fallback ไป cache ตอนออฟไลน์)
  if (url.pathname.endsWith('.php') && request.mode !== 'navigate') {
    return event.respondWith(
      fetch(request)
        .then(networkResponse => {
          if (networkResponse && networkResponse.status === 200) {
            const cloned = networkResponse.clone();
            caches.open(DYNAMIC_CACHE_NAME).then(cache => cache.put(request, cloned));
          }
          return networkResponse;
        })
        .catch(() => caches.match(request))
    );
  }


  // กลยุทธ์ที่ 1: Network First สำหรับหน้าเว็บ (HTML/PHP)
  // `request.mode === 'navigate'` หมายถึงการร้องขอหน้าเว็บโดยตรงจากผู้ใช้
  if (request.mode === 'navigate') {
    return event.respondWith(
      fetch(request)
        .then(response => {
          // ถ้า fetch สำเร็จ, clone response แล้วเก็บลงใน dynamic cache
          const clonedResponse = response.clone();
          caches.open(DYNAMIC_CACHE_NAME).then(cache => {
            cache.put(request, clonedResponse);
          });
          return response;
        })
        .catch(() => {
          // ถ้า fetch ไม่สำเร็จ (ออฟไลน์), ให้ไปหาจาก cache แทน
          // ซึ่งอาจจะเป็นหน้าเปล่าๆ หรือหน้าที่เคยเข้าล่าสุด
          return caches.match(request).then(cachedResponse => {
            return cachedResponse || caches.match('/'); // ถ้าไม่เจอหน้านั้นเลย ให้กลับไปหน้าหลัก
          });
        })
    );
  }

  // กลยุทธ์ที่ 2: Cache First, falling back to Network สำหรับไฟล์ Static อื่นๆ
  // (CSS, JS, Fonts, Images ที่ไม่ได้ถูก cache ตอน install)
  return event.respondWith(
    caches.match(request)
      .then(cachedResponse => {
        // ถ้าเจอใน cache ให้ส่งกลับไปเลย (เร็วมาก)
        if (cachedResponse) {
          return cachedResponse;
        }

        // ถ้าไม่เจอใน cache, ให้ไป fetch จาก network
        return fetch(request).then(networkResponse => {
          // ตรวจสอบว่าเป็น response ที่ถูกต้องก่อนเก็บลง cache
          if (!networkResponse || networkResponse.status !== 200 || networkResponse.type !== 'basic' && networkResponse.type !== 'cors') {
              return networkResponse;
          }

          // Clone response แล้วเก็บลง dynamic cache เพื่อใช้ครั้งต่อไป
          const clonedResponse = networkResponse.clone();
          caches.open(DYNAMIC_CACHE_NAME).then(cache => {
            cache.put(request, clonedResponse);
          });
          return networkResponse;
        }).catch(() => {
          if (request.destination === 'image') {
            return TRANSPARENT_IMAGE_RESPONSE.clone();
          }

          return new Response('', {
            status: 503,
            statusText: 'Service Unavailable'
          });
        });
      })
  );
});

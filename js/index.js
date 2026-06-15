document.addEventListener('DOMContentLoaded', function() {
    const userAvatar = APP_CONFIG.userAvatar;
    // --- ส่วนของนาฬิกา ---
    const timeDisplayElement = document.getElementById('current-time-display');
    function updateTime() { if (timeDisplayElement) { const now = new Date(); const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }; timeDisplayElement.textContent = now.toLocaleString('th-TH', options); } }
    updateTime();
    setInterval(updateTime, 1000);

    // --- JavaScript สำหรับ Modal สร้างโพสต์ ---
    const modal = document.getElementById('create-post-modal');
    if (modal) {
        const modalTrigger = document.getElementById('post-modal-trigger');
        const closeModalBtn = document.getElementById('modal-close-btn');
        const modalPostForm = document.getElementById('modal-post-form');
        const submitBtn = document.getElementById('submit-post-btn');
        const feedbackDiv = document.getElementById('post-feedback');
        const addPhotoBtn = document.getElementById('add-photo-btn');
        const mediaInput = document.getElementById('post-media-input');
        const mediaPreviewContainer = document.getElementById('media-preview-container');
        let selectedFile = null;

        function openModal() { modal.classList.add('active'); document.getElementById('modal-post-textarea').focus(); }
        function closeModal() { 
            modal.classList.remove('active');
            modalPostForm.reset();
            mediaPreviewContainer.innerHTML = '';
            selectedFile = null;
            feedbackDiv.style.display = 'none';
        }

        if (modalTrigger) { modalTrigger.addEventListener('click', openModal); }
        if (closeModalBtn) { closeModalBtn.addEventListener('click', closeModal); }
        modal.addEventListener('click', function(e) { if (e.target === modal) { closeModal(); } });
        addPhotoBtn.addEventListener('click', () => mediaInput.click());

        mediaInput.addEventListener('change', (event) => {
            const file = event.target.files[0];
            if (file) {
                selectedFile = file;
                const reader = new FileReader();
                reader.onload = function(e) {
                    mediaPreviewContainer.innerHTML = `<img src="${e.target.result}" alt="Preview"><button type="button" id="remove-media-btn">&times;</button>`;
                    document.getElementById('remove-media-btn').addEventListener('click', () => {
                        mediaInput.value = ''; mediaPreviewContainer.innerHTML = ''; selectedFile = null;
                    });
                }
                reader.readAsDataURL(file);
            }
        });

        modalPostForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const postContent = document.getElementById('modal-post-textarea').value.trim();
            if (!postContent && !selectedFile) {
                feedbackDiv.textContent = 'กรุณาใส่ข้อความหรือเลือกรูปภาพ';
                feedbackDiv.style.display = 'block';
                return;
            }
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังโพสต์...';
            feedbackDiv.style.display = 'none';
            const formData = new FormData();
            formData.append('content', postContent);
            if (selectedFile) formData.append('post_media', selectedFile);
            
            // Add CSRF token
            formData.append('csrf_token', APP_CONFIG.csrfToken);

            fetch(APP_CONFIG.baseUrl + 'api/create_post.php', { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    throw new Error(data.message || 'เกิดข้อผิดพลาดไม่ทราบสาเหตุ');
                }
            })
            .catch(error => {
                feedbackDiv.textContent = 'เกิดข้อผิดพลาด: ' + error.message;
                feedbackDiv.style.display = 'block';
            })
            .finally(() => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> โพสต์';
            });
        });
    }

    // --- JavaScript สำหรับ Likes, Comments, และ Image Lightbox ---
    const newsFeedContainer = document.getElementById('news-feed-container');
    const lightbox = document.getElementById('image-lightbox');
    const lightboxImage = document.getElementById('lightbox-image');
    const lightboxCloseBtn = document.getElementById('lightbox-close-btn');

    function closeLightbox() {
        if (lightbox) lightbox.classList.remove('active');
    }

    if (lightboxCloseBtn) lightboxCloseBtn.addEventListener('click', closeLightbox);
    if (lightbox) lightbox.addEventListener('click', (e) => { if (e.target === lightbox) closeLightbox(); });

    if (newsFeedContainer) {
        newsFeedContainer.addEventListener('click', function(e) {
            const likeBtn = e.target.closest('.like-btn');
            const commentBtn = e.target.closest('.comment-btn');
            const mediaImg = e.target.closest('.post-media img');
            const commentLikeBtn = e.target.closest('.comment-like-btn');
            const replyBtn = e.target.closest('.comment-reply-btn');
            const pinBtn = e.target.closest('.pin-btn');

            if (likeBtn) {
                const postId = likeBtn.dataset.postId;
                fetch(APP_CONFIG.baseUrl + 'api/toggle_like.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId, csrf_token: APP_CONFIG.csrfToken }) })
                .then(res => res.json()).then(data => {
                    if (data.success) {
                        const postElement = document.getElementById('post-' + postId);
                        postElement.querySelector('.like-count').textContent = data.likeCount + ' ถูกใจ';
                        likeBtn.classList.toggle('liked', data.userLiked);
                    }
                }).catch(console.error);
            }

            if (commentBtn) {
                const postElement = commentBtn.closest('.post-item');
                const commentsWrapper = postElement.querySelector('.comments-wrapper');
                commentsWrapper.classList.toggle('active');
                if (commentsWrapper.classList.contains('active')) {
                    postElement.querySelector('.main-comment-form .comment-input').focus();
                }
            }

            if (mediaImg) {
                if (lightbox && lightboxImage) {
                    lightboxImage.src = mediaImg.src;
                    lightbox.classList.add('active');
                }
            }

            if (commentLikeBtn) {
                const commentId = commentLikeBtn.dataset.commentId;
                fetch(APP_CONFIG.baseUrl + 'api/toggle_comment_like.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ comment_id: commentId, csrf_token: APP_CONFIG.csrfToken }) })
                .then(res => res.json()).then(data => {
                    if (data.success) {
                        const commentElement = document.getElementById('comment-' + commentId);
                        const summary = commentElement.querySelector('.comment-like-summary');
                        const countSpan = summary.querySelector('.comment-like-count');
                        countSpan.textContent = data.likeCount;
                        summary.classList.toggle('visible', data.likeCount > 0);
                        commentLikeBtn.classList.toggle('liked', data.userLiked);
                    }
                }).catch(console.error);
            }

            if (replyBtn) {
                const parentComment = replyBtn.closest('.comment-item');
                const replyContainer = parentComment.querySelector('.reply-form-container');
                document.querySelectorAll('.reply-form-container').forEach(c => { if (c !== replyContainer) c.innerHTML = ''; });
                if (replyContainer.innerHTML === '') {
                    const postId = replyBtn.dataset.postId;
                    const parentId = replyBtn.dataset.parentId;
                    const formHTML = `
                        <div class="comment-form-container is-reply">
                            <div class="comment-form-wrapper">
                                <img src="${userAvatar}" alt="Your Avatar" class="comment-avatar">
                                <form class="comment-form reply-form" data-post-id="${postId}" data-parent-id="${parentId}">
                                    <textarea class="comment-input" placeholder="เขียนตอบกลับ..." rows="1"></textarea>
                                    <button type="submit" class="comment-submit-btn"><i class="fas fa-paper-plane"></i></button>
                                </form>
                            </div>
                        </div>`;
                    replyContainer.innerHTML = formHTML;
                    const newTextarea = replyContainer.querySelector('.comment-input');
                    newTextarea.focus();
                    autoResizeTextarea(newTextarea);
                } else {
                    replyContainer.innerHTML = '';
                }
            }
            
            if (pinBtn) {
                const postId = pinBtn.dataset.postId;
                fetch(APP_CONFIG.baseUrl + 'api/toggle_pin_post.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ post_id: postId, csrf_token: APP_CONFIG.csrfToken }) })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        window.location.reload();
                    } else {
                        alert(data.message || 'เกิดข้อผิดพลาด');
                    }
                }).catch(console.error);
            }
        });

        newsFeedContainer.addEventListener('submit', function(e) {
            if (e.target.classList.contains('comment-form')) {
                e.preventDefault();
                const form = e.target;
                const postId = form.dataset.postId;
                const parentId = form.dataset.parentId || null;
                const input = form.querySelector('.comment-input');
                const content = input.value.trim();

                if (content) {
                    fetch(APP_CONFIG.baseUrl + 'api/add_comment.php', { 
                        method: 'POST', 
                        headers: { 'Content-Type': 'application/json' }, 
                        body: JSON.stringify({ post_id: postId, content: content, parent_id: parentId, csrf_token: APP_CONFIG.csrfToken }) 
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            const postElement = document.getElementById('post-' + postId);
                            const commentCountElement = postElement.querySelector('.comment-count');
                            commentCountElement.textContent = data.commentCount + ' ความคิดเห็น';

                            const newCommentElement = document.createElement('div');
                            newCommentElement.className = 'comment-item';
                            newCommentElement.id = 'comment-' + data.comment.id;
                            newCommentElement.innerHTML = `
                                <img src="${data.comment.author_avatar}" alt="Commenter Avatar" class="comment-avatar">
                                <div class="comment-body">
                                    <div class="comment-content-wrapper">
                                        <div class="comment-content">
                                            <div class="comment-author">${data.comment.author_name}</div>
                                            <div class="comment-text">${data.comment.content.replace(/\n/g, '<br>')}</div>
                                        </div>
                                        <div class="comment-like-summary">
                                            <i class="fas fa-thumbs-up"></i> <span class="comment-like-count">0</span>
                                        </div>
                                    </div>
                                    <div class="comment-actions">
                                        <button class="comment-like-btn" data-comment-id="${data.comment.id}">ถูกใจ</button> &middot; 
                                        <button class="comment-reply-btn" data-post-id="${postId}" data-parent-id="${data.comment.id}">ตอบกลับ</button> &middot; 
                                        <span class="comment-timestamp">${data.comment.timestamp}</span>
                                    </div>
                                    <div class="reply-form-container"></div>
                                    <div class="comment-replies"></div>
                                </div>`;

                            if (parentId) {
                                const parentComment = document.getElementById('comment-' + parentId);
                                let repliesContainer = parentComment.querySelector('.comment-replies');
                                if (!repliesContainer) {
                                    repliesContainer = document.createElement('div');
                                    repliesContainer.className = 'comment-replies';
                                    parentComment.querySelector('.comment-body').appendChild(repliesContainer);
                                }
                                repliesContainer.appendChild(newCommentElement);
                                form.closest('.comment-form-container').remove();
                            } else {
                                const commentsSection = postElement.querySelector('.post-comments-section');
                                commentsSection.prepend(newCommentElement);
                                input.value = '';
                                autoResizeTextarea(input);
                            }
                        }
                    }).catch(console.error);
                }
            }
        });

        function autoResizeTextarea(textarea) {
            textarea.style.height = 'auto';
            textarea.style.height = (textarea.scrollHeight) + 'px';
        }

        newsFeedContainer.addEventListener('input', function(e) {
            if (e.target.classList.contains('comment-input')) {
                autoResizeTextarea(e.target);
            }
        });
    }
});

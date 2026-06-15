const qwAccountsByGroup = window.JOURNAL_CONFIG.qwAccountsByGroup || {};

(function () {
    const modal       = document.getElementById('quickwinImportModal');
    const openBtn     = document.getElementById('importQuickwinBtn');
    const closeBtn    = document.getElementById('closeQuickwinModal');
    const step1       = document.getElementById('qwStep1');
    const step2       = document.getElementById('qwStep2');
    const errorBox    = document.getElementById('qwError');
    const parseBtn    = document.getElementById('qwParseBtn');
    const backBtn     = document.getElementById('qwBackBtn');
    const confirmBtn  = document.getElementById('qwConfirmBtn');
    const previewBody = document.getElementById('qwPreviewBody');
    const summaryBar  = document.getElementById('qwSummaryBar');

    let parsedRows = [];
    let qwMode = 'normal';

    const modalTitle = document.getElementById('qwModalTitle');

    const QW_MODE_META = {
        normal:  { label: 'นำเข้ารายการรับเงินจาก Quickwin Excel',                            groupKey: null,        unitLabel: 'กลุ่มลูกค้า' },
        network: { label: 'โหมดเครือข่าย — ทุกประเภท (Column M)',                             groupKey: 'เครือข่าย', unitLabel: 'สาขา'        },
        dcwork:  { label: 'โหมดเครือข่าย — Callin / DP / Online / เข้ารับ / SD (Column M)',   groupKey: 'เครือข่าย', unitLabel: 'สาขา'        },
    };

    function setMode(mode) {
        qwMode = mode;
        document.querySelectorAll('.qw-mode-btn').forEach(b => {
            b.classList.toggle('qw-mode-active', b.dataset.qwmode === mode);
        });
        const meta = QW_MODE_META[mode] || QW_MODE_META.normal;
        modalTitle.textContent = meta.label;

        const groupSel = document.getElementById('qwDefaultGroup');
        if (meta.groupKey) {
            const opt = Array.from(groupSel.options).find(o => o.value.includes(meta.groupKey));
            if (opt) groupSel.value = opt.value;
        } else {
            const saved = localStorage.getItem('qwDefaultGroup_' + getCenterId());
            groupSel.value = saved || '';
        }
    }

    document.querySelectorAll('.qw-mode-btn').forEach(btn => {
        btn.addEventListener('click', () => setMode(btn.dataset.qwmode));
    });

    function autoPickAccount(row, accounts) {
        if (!accounts || !accounts.length) return '';
        const val = a => a.account_code + ' ' + a.description;
        // Special customer (e.g. DC041 = งานปุ๋ย)
        const special = accounts.find(a => row.notes && a.description.includes(row.notes));
        if (special) return val(special);
        // Credit-only row
        if (row.promo_amount > 0 && row.cash_amount === 0 && row.cod_amount === 0) {
            const cr = accounts.find(a => a.description.includes('Cr.') || a.description.includes('เครดิต'));
            if (cr) return val(cr);
        }
        // COD dominant
        if (row.cod_amount > 0 && row.cod_amount >= row.cash_amount) {
            const cod = accounts.find(a => a.description.includes('ปลายทาง') && !a.description.includes('Cr.'));
            if (cod) return val(cod);
        }
        // Default: ต้นทาง (skip Cr./คืน/DC041)
        const origin = accounts.find(a =>
            a.description.includes('ต้นทาง') &&
            !a.description.includes('Cr.') &&
            !a.description.includes('คืน') &&
            !a.description.match(/DC\d/)
        );
        if (origin) return val(origin);
        return val(accounts[0]);
    }

    function getCenterId() {
        return document.querySelector('[name="center_id"]')?.value || '0';
    }

    function openModal() {
        resetModal();
        // restore last-used account group for this center
        const saved = localStorage.getItem('qwDefaultGroup_' + getCenterId());
        if (saved) document.getElementById('qwDefaultGroup').value = saved;
        modal.style.display = 'flex';
    }

    function closeModal() {
        modal.style.display = 'none';
    }

    function resetModal() {
        step1.style.display = '';
        step2.style.display = 'none';
        errorBox.style.display = 'none';
        errorBox.textContent = '';
        document.getElementById('qwExcelFile').value = '';
        parsedRows = [];
        setMode('normal');
    }

    function showError(msg) {
        errorBox.textContent = msg;
        errorBox.style.display = 'block';
    }

    function fmt(n) {
        return (+n).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function getCurrentGroupAccounts() {
        const g = document.getElementById('qwDefaultGroup').value;
        return g ? (qwAccountsByGroup[g] || []) : [];
    }

    function renderPreview(rows) {
        previewBody.innerHTML = '';
        const groupAccts = getCurrentGroupAccounts();
        rows.forEach((row, i) => {
            const matched = row.matched;
            const tr = document.createElement('tr');
            tr.style.background = matched ? '' : '#fffbeb';
            const matchedCell = matched
                ? `<span style="color:#16a34a; font-size:.85rem;"><i class="fas fa-check-circle"></i> พบแล้ว</span>`
                : `<div style="font-size:.8rem; color:#d97706; margin-bottom:.3rem;"><i class="fas fa-exclamation-triangle"></i> ไม่พบ — กรอกชื่อเพื่อสร้างใหม่</div>
                   <input type="text" class="qw-new-name" data-idx="${i}"
                     placeholder="ชื่อสาขา/ลูกค้า..."
                     value="${escHtml(row.description)}"
                     style="width:100%; padding:.3rem .5rem; border:1px solid #fbbf24; border-radius:.35rem; font-size:.82rem; font-family:inherit; box-sizing:border-box;">`;
            let acct = autoPickAccount(row, groupAccts);
            if (!acct && groupAccts.length > 0) {
                const a = groupAccts[0];
                acct = a.account_code + ' ' + a.description;
            }
            const acctCell = acct
                ? `<span style="font-size:.78rem; color:#1d4ed8;">${escHtml(acct)}</span>`
                : `<span style="font-size:.78rem; color:#94a3b8;">— ยังไม่ระบุ —</span>`;
            tr.innerHTML = `
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:center;">
                    <input type="checkbox" class="qw-check" data-idx="${i}" checked style="width:16px; height:16px; cursor:pointer;">
                </td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9;">
                    <div style="font-weight:500;">${escHtml(row.notes)}</div>
                    <div style="font-size:.8rem; color:#64748b;">${escHtml(row.description)}</div>
                </td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:right;">${fmt(row.amount)}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:right; color:${row.cash_amount>0?'#166534':'#94a3b8'};">${fmt(row.cash_amount)}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:right; color:${row.cod_amount>0?'#991b1b':'#94a3b8'};">${fmt(row.cod_amount)}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:right; color:${row.promo_amount>0?'#1d4ed8':'#94a3b8'};">${fmt(row.promo_amount)}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:right; color:${row.credit_amount>0?'#7c3aed':'#94a3b8'};">${fmt(row.credit_amount)}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9; text-align:right; color:${row.transfer_2020>0?'#0369a1':'#94a3b8'};">${fmt(row.transfer_2020)}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9;">${matchedCell}</td>
                <td style="padding:.4rem .6rem; border-bottom:1px solid #f1f5f9;">${acctCell}</td>`;
            previewBody.appendChild(tr);
        });
    }

    function escHtml(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    openBtn.addEventListener('click', openModal);
    closeBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
    backBtn.addEventListener('click', () => { step1.style.display = ''; step2.style.display = 'none'; });

    document.getElementById('qwDefaultGroup').addEventListener('change', function () {
        localStorage.setItem('qwDefaultGroup_' + getCenterId(), this.value);
        if (step2.style.display !== 'none' && parsedRows.length) renderPreview(parsedRows);
    });

    parseBtn.addEventListener('click', async () => {
        const fileInput = document.getElementById('qwExcelFile');
        const dateInput = document.getElementById('qwItemDate');
        errorBox.style.display = 'none';

        if (!fileInput.files.length) {
            showError('กรุณาเลือกไฟล์ Excel ก่อน');
            return;
        }

        const fd = new FormData();
        fd.append('excel_file', fileInput.files[0]);
        fd.append('item_date', dateInput.value);
        fd.append('mode', qwMode);

        parseBtn.disabled = true;
        parseBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังวิเคราะห์...';

        try {
            const res = await fetch(window.JOURNAL_CONFIG.baseUrl + 'pages/accounting/parse_quickwin_excel.php', {
                method: 'POST',
                body: fd,
            });
            const data = await res.json();

            if (data.error) {
                showError(data.error);
                return;
            }

            parsedRows = data.rows;

            const isNetworkLike = data.mode !== 'normal';
            const modeMeta = QW_MODE_META[data.mode] || QW_MODE_META.normal;
            const modeColors = { normal:'#2563eb', network:'#7c3aed', callin:'#3b82f6', droppoint:'#10b981', online:'#f59e0b', inbound:'#8b5cf6', sd:'#ef4444' };
            const modeLabelHtml = isNetworkLike
                ? `<span style="background:${modeColors[data.mode]||'#7c3aed'}; color:#fff; border-radius:.35rem; padding:.15rem .55rem; font-size:.78rem; font-weight:600;">${data.mode_label||data.mode}</span>`
                : '';
            const commColInfo = (data.mode === 'network')
                ? (data.commission_col
                    ? `<span style="color:#0369a1;">💰 ค่าคอม: col ${data.commission_col}</span>`
                    : `<span style="color:#dc2626;">⚠️ ไม่พบคอลัมน์ค่าคอมมิชชั่น</span>`)
                : '';
            summaryBar.innerHTML = `
                ${modeLabelHtml}
                <span>📦 <strong>${data.count}</strong> ${modeMeta.unitLabel}</span>
                <span style="color:#16a34a;">✅ <strong>${data.matched_count}</strong> จับคู่ได้</span>
                <span style="color:#d97706;">⚠️ <strong>${data.count - data.matched_count}</strong> ไม่พบในระบบ</span>
                ${commColInfo}
            `;

            renderPreview(parsedRows);
            step1.style.display = 'none';
            step2.style.display = '';

        } catch (err) {
            showError('เกิดข้อผิดพลาด: ' + err.message);
        } finally {
            parseBtn.disabled = false;
            parseBtn.innerHTML = '<i class="fas fa-search"></i> วิเคราะห์ไฟล์';
        }
    });

    confirmBtn.addEventListener('click', async () => {
        const checked = Array.from(previewBody.querySelectorAll('.qw-check:checked'));
        if (!checked.length) {
            alert('กรุณาเลือกอย่างน้อยหนึ่งรายการ');
            return;
        }

        const selectedGroup  = document.getElementById('qwDefaultGroup').value;
        const groupAccounts  = selectedGroup ? (qwAccountsByGroup[selectedGroup] || []) : [];
        const csrfToken = document.querySelector('input[name="csrf_token"]').value;

        // Network mode: find the network account group key directly from the JS object
        let networkCategory = '';
        if (qwMode === 'network') {
            const networkKey = Object.keys(qwAccountsByGroup).find(k => k.includes('เครือข่าย'));
            if (networkKey && qwAccountsByGroup[networkKey].length > 0) {
                const a = qwAccountsByGroup[networkKey][0];
                networkCategory = a.account_code + ' ' + a.description;
            }
        }

        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังบันทึก...';

        try {
            // For each checked unmatched row that has a name filled in, create the customer first
            for (const cb of checked) {
                const idx = +cb.dataset.idx;
                const row = parsedRows[idx];
                if (!row || row.customer_id > 0) continue;

                const nameInput = previewBody.querySelector(`.qw-new-name[data-idx="${idx}"]`);
                const newName = nameInput ? nameInput.value.trim() : '';
                if (!newName) continue;

                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                fd.append('branch_code', row.notes || '');
                fd.append('branch_name', newName);

                const res = await fetch(window.JOURNAL_CONFIG.baseUrl + 'pages/accounting/quickwin_add_customer.php', {
                    method: 'POST',
                    body: fd,
                });
                const data = await res.json();

                if (data.success && data.customer_id) {
                    row.customer_id = data.customer_id;
                    row.description = newName;
                }
            }

            // Clear existing rows before importing fresh data
            removeTotalRows();
            receivedBody.innerHTML = '';

            // Now create journal rows for all checked items
            checked.forEach(cb => {
                const row = parsedRows[+cb.dataset.idx];
                if (!row) return;
                let category = networkCategory || autoPickAccount(row, groupAccounts);
                if (!category && groupAccounts.length > 0) {
                    const a = groupAccounts[0];
                    category = a.account_code + ' ' + a.description;
                }
                createReceivedRow({ ...row, category });
                if (qwMode === 'network' && row.commission_amount > 0) {
                    createPaymentRow({
                        payment_type:     '2.3ค่าชิ้นเครือข่าย รับ 9 จังหวัด BS',
                        item_description: row.description,
                        item_date:        row.item_date,
                        amount:           row.commission_amount,
                    });
                }
            });

            updateAllTotals();
            closeModal();
        } catch (err) {
            alert('เกิดข้อผิดพลาด: ' + err.message);
        } finally {
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = '<i class="fas fa-check"></i> นำเข้ารายการที่เลือก';
        }
    });
})();

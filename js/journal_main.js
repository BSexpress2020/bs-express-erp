const receivedBody = document.getElementById('receivedBody');
const paymentBody = document.getElementById('paymentBody');
const receivedTemplate = document.getElementById('receivedRowTemplate');
const paymentTemplate = document.getElementById('paymentRowTemplate');
const addReceivedRowButton = document.getElementById('addReceivedRow');
const addPaymentRowButton = document.getElementById('addPaymentRow');
const exportCsvButton = document.getElementById('exportCsv');
const clearDraftButton = document.getElementById('clearDraft');
const searchInput = document.getElementById('journalSearch');
const initialReceivedData = window.JOURNAL_CONFIG.initialReceivedData || [];
const initialPaymentData = window.JOURNAL_CONFIG.initialPaymentData || [];
const draftKey = 'journal_draft_blank_v1';
const savedSuccessfully = window.JOURNAL_CONFIG.message;
const loadedFromDb = window.JOURNAL_CONFIG.loadedRecord;

function asNumber(value) {
    const n = parseFloat(String(value ?? '').replace(/,/g, ''));
    return Number.isFinite(n) ? n : 0;
}

function money(value) {
    return asNumber(value).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function setNumber(input, value) {
    input.value = asNumber(value).toFixed(2);
}

const QW_TYPE_CATEGORY = {
    'Callin':     'BS-CALL - บัญชี Callin',
    'DropPoint':  'BS-DP - บัญชี DropPoint',
    'Online':     'BS-ONL - บัญชี Online',
    'งานเข้ารับ': 'BS-INB - บัญชี งานเข้ารับ',
    'SD':         'บัญชี SaleDriver',
};

function createReceivedRow(data = {}) {
    const row = receivedTemplate.content.cloneNode(true);
    const tr = row.querySelector('tr');
    const catFld  = tr.querySelector('[name="received_category[]"]');
    const descFld = tr.querySelector('[name="received_description[]"]');
    const custSel = tr.querySelector('[name="received_customer_id[]"]');

    // หมวดบัญชี: ถ้ามี parcel_type จาก Quickwin ให้ autofill, มิฉะนั้นใช้ค่าที่ส่งมา
    catFld.value  = (data.parcel_type && QW_TYPE_CATEGORY[data.parcel_type])
        ? QW_TYPE_CATEGORY[data.parcel_type]
        : (data.category || data.account_category || '');
    descFld.value = data.description || '';

    // Ensure option exists in dropdown (may be newly auto-created during import)
    if (data.customer_id) {
        let opt = custSel.querySelector(`option[value="${data.customer_id}"]`);
        if (!opt && data.customer_label) {
            opt = document.createElement('option');
            opt.value = data.customer_id;
            opt.textContent = data.customer_label;
            custSel.appendChild(opt);
        } else if (opt && data.customer_label && data.contact_name_update) {
            // Update label to show real name instead of DC branch code
            opt.textContent = data.customer_label;
        }
    }
    custSel.value = data.customer_id || '';

    // Auto-fill description from customer name only when description is empty
    custSel.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        if (opt && opt.value && !descFld.value) descFld.value = opt.textContent.trim();
    });
    // If customer auto-matched but description is blank, fill now
    if (data.customer_id && !descFld.value) {
        const opt = custSel.querySelector(`option[value="${data.customer_id}"]`);
        if (opt) descFld.value = opt.textContent.trim();
    }
    tr.querySelector('[name="received_date[]"]').value = data.item_date || window.JOURNAL_CONFIG.currentDate;

    const cashAmt     = +data.cash_amount   || 0;
    const otherAmt    = +data.other_amount  || 0;
    const codAmt      = +data.cod_amount    || 0;
    const promoAmt    = +data.promo_amount  || 0;
    const creditAmt   = +data.credit_amount || 0;
    const transferAmt = +data.transfer_2020 || 0;
    const amt         = +data.amount        || 0;
    const totalBreakdown = cashAmt + otherAmt + codAmt + promoAmt + creditAmt + transferAmt;
    // Old PREPAID rows: amount > 0 but every bucket = 0 → treat as cash at origin
    // Skip fallback when dest_collect > 0 (payment is at destination, not cash at origin)
    const effectiveCash = (totalBreakdown === 0 && amt > 0 && !(+data.dest_collect > 0)) ? amt : cashAmt;

    setNumber(tr.querySelector('[name="received_amount[]"]'), amt);
    setNumber(tr.querySelector('[name="received_origin_collect[]"]'), +data.origin_collect || effectiveCash);
    setNumber(tr.querySelector('[name="received_dest_collect[]"]'), +data.dest_collect   || codAmt);
    setNumber(tr.querySelector('[name="received_other_province[]"]'), +data.other_province_amount || 0);
    setNumber(tr.querySelector('[name="received_bs9_province[]"]'),   +data.bs9_province_amount   || 0);
    setNumber(tr.querySelector('[name="received_cash[]"]'),    effectiveCash);
    setNumber(tr.querySelector('[name="received_other[]"]'),   otherAmt);
    setNumber(tr.querySelector('[name="received_cod[]"]'),     codAmt);
    setNumber(tr.querySelector('[name="received_promo[]"]'),   promoAmt);
    setNumber(tr.querySelector('[name="received_credit[]"]'),  creditAmt);
    setNumber(tr.querySelector('[name="received_transfer[]"]'),transferAmt);
    tr.querySelector('[name="received_notes[]"]').value = data.notes || '';
    tr.querySelector('[name="received_contact_name_update[]"]').value = data.contact_name_update || '';
    updateReceivedTotalsForRow(tr);
    receivedBody.appendChild(tr);
    updateRowNumbers();
}

const PAYMENT_TYPES_KEY = 'journal_payment_custom_types';

function getCustomPaymentTypes() {
    try { return JSON.parse(localStorage.getItem(PAYMENT_TYPES_KEY) || '[]'); } catch { return []; }
}

function saveCustomPaymentTypes(types) {
    localStorage.setItem(PAYMENT_TYPES_KEY, JSON.stringify(types));
}

function injectCustomPaymentTypes(sel) {
    sel.querySelectorAll('option[data-custom], option[data-add-new]').forEach(o => o.remove());
    const types = getCustomPaymentTypes();
    if (types.length) {
        const div = document.createElement('option');
        div.disabled = true; div.textContent = '──────────'; div.dataset.custom = '1';
        sel.appendChild(div);
        types.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t; opt.textContent = '✏️ ' + t; opt.dataset.custom = '1';
            sel.appendChild(opt);
        });
    }
    const addOpt = document.createElement('option');
    addOpt.value = '__add_new__'; addOpt.textContent = '⊕ เพิ่มประเภทใหม่...'; addOpt.dataset.addNew = '1';
    sel.appendChild(addOpt);
}

function refreshAllPaymentSelects() {
    document.querySelectorAll('[name="payment_type[]"]').forEach(s => injectCustomPaymentTypes(s));
}

function updateRowNumbers() {
    receivedBody.querySelectorAll('tr:not(#received-total-row)').forEach((tr, i) => {
        const td = tr.querySelector('.col-num');
        if (td) td.textContent = i + 1;
    });
    paymentBody.querySelectorAll('tr:not(#payment-total-row)').forEach((tr, i) => {
        const td = tr.querySelector('.col-num');
        if (td) td.textContent = i + 1;
    });
}

function updateTypeDeleteBtn(tr) {
    const sel = tr?.querySelector('[name="payment_type[]"]');
    const btn = tr?.querySelector('.del-custom-type');
    if (!sel || !btn) return;
    btn.style.display = getCustomPaymentTypes().includes(sel.value) ? 'inline-block' : 'none';
}

function initManageTypesModal() {
    const modal    = document.getElementById('manageTypesModal');
    const openBtn  = document.getElementById('managePaymentTypesBtn');
    const closeBtn = document.getElementById('closeManageTypesModal');
    const list     = document.getElementById('customTypesList');
    const input    = document.getElementById('newTypeInput');
    const addBtn   = document.getElementById('addTypeBtn');
    const errBox   = document.getElementById('manageTypesError');

    function renderList() {
        list.innerHTML = '';
        const types = getCustomPaymentTypes();
        if (!types.length) {
            list.innerHTML = '<div style="font-size:.83rem; color:#94a3b8; padding:.3rem 0;">— ยังไม่มีประเภทที่สร้างเอง —</div>';
            return;
        }
        types.forEach((t, i) => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex; align-items:center; gap:.5rem; padding:.35rem .75rem; background:#f0f9ff; border-radius:.4rem;';
            row.innerHTML = `<span style="flex:1; font-size:.88rem; color:#0f172a;">✏️ ${t}</span>
                <button type="button" data-idx="${i}" style="background:#fef2f2; border:1px solid #fecaca; border-radius:.35rem; padding:.15rem .5rem; font-size:.78rem; color:#dc2626; cursor:pointer;"><i class="fas fa-trash"></i></button>`;
            row.querySelector('button').addEventListener('click', () => {
                const types2 = getCustomPaymentTypes();
                types2.splice(i, 1);
                saveCustomPaymentTypes(types2);
                // reset rows that used this type
                document.querySelectorAll('[name="payment_type[]"]').forEach(s => {
                    if (s.value === t) s.value = '';
                });
                refreshAllPaymentSelects();
                renderList();
            });
            list.appendChild(row);
        });
    }

    function addType() {
        errBox.style.display = 'none';
        const name = input.value.trim();
        if (!name) { errBox.textContent = 'กรุณาพิมพ์ชื่อประเภท'; errBox.style.display = 'block'; return; }
        const types = getCustomPaymentTypes();
        if (types.includes(name)) { errBox.textContent = 'มีประเภทนี้อยู่แล้ว'; errBox.style.display = 'block'; return; }
        types.push(name);
        saveCustomPaymentTypes(types);
        refreshAllPaymentSelects();
        input.value = '';
        renderList();
    }

    openBtn.addEventListener('click', () => { renderList(); modal.style.display = 'flex'; input.value = ''; errBox.style.display = 'none'; });
    closeBtn.addEventListener('click', () => { modal.style.display = 'none'; });
    modal.addEventListener('click', e => { if (e.target === modal) modal.style.display = 'none'; });
    addBtn.addEventListener('click', addType);
    input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addType(); } });
}

function createPaymentRow(data = {}) {
    const row = paymentTemplate.content.cloneNode(true);
    const tr = row.querySelector('tr');
    const typeEl = tr.querySelector('[name="payment_type[]"]');
    if (typeEl) {
        injectCustomPaymentTypes(typeEl);
        if (data.payment_type) {
            typeEl.value = data.payment_type;
            if (typeEl.value !== data.payment_type) {
                const types = getCustomPaymentTypes();
                if (!types.includes(data.payment_type)) { types.push(data.payment_type); saveCustomPaymentTypes(types); }
                injectCustomPaymentTypes(typeEl);
                typeEl.value = data.payment_type;
            }
        }
    }
    const branchSel = tr.querySelector('[name="payment_branch[]"]');
    if (branchSel && data.payment_branch) branchSel.value = data.payment_branch;
    tr.querySelector('[name="payment_description[]"]').value = data.item_description || '';
    tr.querySelector('[name="payment_payee[]"]').value = data.payee || '';
    tr.querySelector('[name="payment_date[]"]').value = data.item_date || window.JOURNAL_CONFIG.currentDate;
    setNumber(tr.querySelector('[name="payment_amount[]"]'), data.amount);
    setNumber(tr.querySelector('[name="payment_wht[]"]'), data.withholding_tax);
    tr.querySelector('[name="payment_notes[]"]').value = data.notes || '';
    updatePaymentTotalsForRow(tr);
    updateTypeDeleteBtn(tr);
    paymentBody.appendChild(tr);
    updateRowNumbers();
}

function updatePaymentBranchOptions() {
    const cats = new Set();
    receivedBody.querySelectorAll('tr:not(#received-total-row) [name="received_category[]"]').forEach(el => {
        const v = el.value.trim();
        if (v) cats.add(v);
    });
    document.querySelectorAll('[name="payment_branch[]"]').forEach(sel => {
        const cur = sel.value;
        while (sel.options.length > 1) sel.remove(1);
        cats.forEach(cat => {
            const opt = document.createElement('option');
            opt.value = cat; opt.textContent = cat;
            sel.appendChild(opt);
        });
        sel.value = cur;
    });
}

function updateReceivedTotalsForRow(row) {
    const amount        = asNumber(row.querySelector('[name="received_amount[]"]').value);
    const originCollect = asNumber(row.querySelector('[name="received_origin_collect[]"]').value);
    const destCollect   = asNumber(row.querySelector('[name="received_dest_collect[]"]').value);
    const otherProvince = asNumber(row.querySelector('[name="received_other_province[]"]').value);
    const bs9Province   = asNumber(row.querySelector('[name="received_bs9_province[]"]').value);
    const cash          = asNumber(row.querySelector('[name="received_cash[]"]').value);
    const other         = asNumber(row.querySelector('[name="received_other[]"]').value);
    const cod           = asNumber(row.querySelector('[name="received_cod[]"]').value);
    const promo         = asNumber(row.querySelector('[name="received_promo[]"]').value);
    const credit        = asNumber(row.querySelector('[name="received_credit[]"]').value);
    const transfer      = asNumber(row.querySelector('[name="received_transfer[]"]').value);
    const total = cash + other + promo + credit + transfer + destCollect;
    row.querySelector('.received-total').value = total.toFixed(2);
    return { amount, originCollect, destCollect, otherProvince, bs9Province, cash, other, cod, promo, credit, transfer, total };
}

function updatePaymentTotalsForRow(row) {
    const amount = asNumber(row.querySelector('[name="payment_amount[]"]').value);
    const tax = asNumber(row.querySelector('[name="payment_wht[]"]').value);
    const total = amount - tax;
    row.querySelector('.payment-total').value = total.toFixed(2);
    return { amount, tax, total };
}

function updateAllTotals() {
    let system = 0, originCollect = 0, destCollect = 0, otherProvince = 0, bs9Province = 0, cash = 0, other = 0, cod = 0, promo = 0, credit = 0, transfer = 0, totalIncome = 0, totalExpense = 0;
    let expenseAmount = 0, expenseTax = 0;
    const catIncome = {};

    receivedBody.querySelectorAll('tr:not(#received-total-row)').forEach(row => {
        const values = updateReceivedTotalsForRow(row);
        system        += values.amount;
        originCollect += values.originCollect;
        destCollect   += values.destCollect;
        otherProvince += values.otherProvince;
        bs9Province   += values.bs9Province;
        cash          += values.cash;
        other         += values.other;
        cod           += values.cod;
        promo         += values.promo;
        credit        += values.credit;
        transfer      += values.transfer;
        totalIncome   += values.total;
        const cat = row.querySelector('[name="received_category[]"]')?.value.trim() || '';
        if (cat) {
            if (!catIncome[cat]) catIncome[cat] = { origin: 0, dest: 0, total: 0 };
            catIncome[cat].origin += values.originCollect;
            catIncome[cat].dest   += values.destCollect;
            catIncome[cat].total  += values.total;
        }
    });

    const catExpense = {};
    paymentBody.querySelectorAll('tr:not(#payment-total-row)').forEach(row => {
        const values = updatePaymentTotalsForRow(row);
        expenseAmount += values.amount;
        expenseTax += values.tax;
        totalExpense += values.total;
        const branch = row.querySelector('[name="payment_branch[]"]')?.value.trim() || '';
        if (branch) catExpense[branch] = (catExpense[branch] || 0) + values.total;
    });

    const cashInHand = cash + other;
    const creditIncome = promo + credit + transfer;
    const balance = cashInHand - totalExpense;

    document.getElementById('summary-system').textContent = money(system);
    document.getElementById('summary-cash-in-hand').textContent = money(cashInHand);
    document.getElementById('summary-credit-income').textContent = money(creditIncome);
    document.getElementById('summary-total-received').textContent = money(totalIncome);
    document.getElementById('summary-total-paid').textContent = money(totalExpense);
    document.getElementById('summary-balance').textContent = money(balance);
    document.getElementById('summaryBalanceCard').classList.toggle('is-negative', balance < 0);
    document.getElementById('footer-origin-collect').textContent = money(originCollect);
    document.getElementById('footer-dest-collect').textContent   = money(destCollect);
    document.getElementById('footer-cash-received').textContent = money(cashInHand);
    document.getElementById('footer-cod-payable').textContent = money(cod);
    document.getElementById('footer-transfer-received').textContent = money(creditIncome);
    document.getElementById('footer-total-received').textContent = money(totalIncome);
    document.getElementById('footer-total-paid').textContent = money(totalExpense);
    document.getElementById('footer-cash-balance').textContent = money(balance);

    const receivedTotalRow = document.querySelector('#received-total-row');
    if (receivedTotalRow) {
        receivedTotalRow.children[1].textContent  = money(system);
        receivedTotalRow.children[2].textContent  = money(originCollect);
        receivedTotalRow.children[3].textContent  = money(destCollect);
        receivedTotalRow.children[4].textContent  = money(otherProvince);
        receivedTotalRow.children[5].textContent  = money(bs9Province);
        receivedTotalRow.children[6].textContent  = money(cash);
        receivedTotalRow.children[7].textContent  = money(other);
        receivedTotalRow.children[8].textContent  = money(cod);
        receivedTotalRow.children[9].textContent  = money(promo);
        receivedTotalRow.children[10].textContent = money(credit);
        receivedTotalRow.children[11].textContent = money(transfer);
        receivedTotalRow.children[12].textContent = money(totalIncome);
    }

    const cashSummaryBalance = originCollect + destCollect - totalExpense;
    document.getElementById('cash-origin-total').textContent  = money(originCollect);
    document.getElementById('cash-dest-total').textContent    = money(destCollect);
    document.getElementById('cash-total-in').textContent      = money(originCollect + destCollect);
    document.getElementById('cash-total-out').textContent     = money(totalExpense);
    document.getElementById('cash-balance-summary').textContent = money(cashSummaryBalance);
    document.getElementById('cashSummaryBalanceCard').classList.toggle('is-negative', cashSummaryBalance < 0);

    const paymentTotalRow = document.querySelector('#payment-total-row');
    if (paymentTotalRow) {
        paymentTotalRow.children[2].textContent = money(expenseAmount);
        paymentTotalRow.children[3].textContent = money(expenseTax);
        paymentTotalRow.children[4].textContent = money(totalExpense);
    }

    document.getElementById('negativeAlert').style.display = 'none';

    // Render per-category breakdown table
    const breakdownBody = document.getElementById('category-breakdown-body');
    if (breakdownBody) {
        breakdownBody.innerHTML = '';
        const allCats = new Set([...Object.keys(catIncome), ...Object.keys(catExpense)]);
        if (allCats.size === 0) {
            breakdownBody.innerHTML = '<tr><td colspan="6" class="text-center" style="color:#9ca3af;padding:.75rem;">—</td></tr>';
        } else {
            allCats.forEach(cat => {
                const inc = catIncome[cat] || { origin: 0, dest: 0, total: 0 };
                const exp = catExpense[cat] || 0;
                const bal = inc.total - exp;
                const tr = document.createElement('tr');
                tr.innerHTML = `<td style="font-weight:500;">${cat}</td>
                    <td class="text-right">${money(inc.origin)}</td>
                    <td class="text-right">${money(inc.dest)}</td>
                    <td class="text-right">${money(inc.total)}</td>
                    <td class="text-right" style="color:${exp > 0 ? '#dc2626' : '#9ca3af'};">${exp > 0 ? money(exp) : '—'}</td>
                    <td class="text-right" style="font-weight:600;color:${bal >= 0 ? '#059669' : '#dc2626'};">${money(bal)}</td>`;
                breakdownBody.appendChild(tr);
            });
        }
        updatePaymentBranchOptions();
    }

    filterRows();
}

function appendTotalRows() {
    const receivedFoot = document.createElement('tr');
    receivedFoot.id = 'received-total-row';
    receivedFoot.innerHTML =
        '<td colspan="5" class="text-center"><strong>Total</strong></td>' +
        '<td class="text-right"></td>' +
        '<td class="text-right col-print-hide"></td>' +
        '<td class="text-right col-print-hide"></td>' +
        '<td class="text-right col-print-hide"></td>' +
        '<td class="text-right col-print-hide"></td>' +
        '<td class="text-right"></td>' +
        '<td class="text-right print-hide"></td>' +
        '<td class="text-right print-hide"></td>' +
        '<td class="text-right print-hide"></td>' +
        '<td class="text-right"></td>' +
        '<td class="text-right"></td>' +
        '<td class="text-right"></td>' +
        '<td class="print-hide"></td><td class="print-hide"></td><td class="print-hide"></td>';
    receivedBody.appendChild(receivedFoot);

    const paymentFoot = document.createElement('tr');
    paymentFoot.id = 'payment-total-row';
    paymentFoot.innerHTML = '<td colspan="2" class="text-center"><strong>Total</strong></td><td class="compact"></td><td class="text-right"></td><td class="text-right"></td><td class="text-right"></td><td class="print-hide"></td><td class="print-hide"></td><td class="print-hide"></td>';
    paymentBody.appendChild(paymentFoot);
}

function removeTotalRows() {
    document.querySelectorAll('#received-total-row, #payment-total-row').forEach(row => row.remove());
}

function rowText(row) {
    return Array.from(row.querySelectorAll('input, select')).map(input => input.value).join(' ').toLowerCase();
}

function filterRows() {
    const query = (searchInput?.value || '').trim().toLowerCase();
    document.querySelectorAll('#receivedBody tr:not(#received-total-row), #paymentBody tr:not(#payment-total-row)').forEach(row => {
        row.style.display = rowText(row).includes(query) ? '' : 'none';
    });
}

function autosaveDraft() {
    removeTotalRows();
    const draft = {
        submitted_date: document.querySelector('[name="submitted_date"]').value,
        center_id: document.querySelector('[name="center_id"]').value,
        status: document.querySelector('[name="status"]').value,
        description: document.querySelector('[name="description"]').value,
        received: Array.from(receivedBody.querySelectorAll('tr')).map(row => ({
            item_date: row.querySelector('[name="received_date[]"]').value,
            category: row.querySelector('[name="received_category[]"]').value,
            description: row.querySelector('[name="received_description[]"]').value,
            customer_id: row.querySelector('[name="received_customer_id[]"]').value,
            amount: row.querySelector('[name="received_amount[]"]').value,
            origin_collect: row.querySelector('[name="received_origin_collect[]"]').value,
            dest_collect: row.querySelector('[name="received_dest_collect[]"]').value,
            other_province_amount: row.querySelector('[name="received_other_province[]"]').value,
            bs9_province_amount: row.querySelector('[name="received_bs9_province[]"]').value,
            cash_amount: row.querySelector('[name="received_cash[]"]').value,
            other_amount: row.querySelector('[name="received_other[]"]').value,
            cod_amount: row.querySelector('[name="received_cod[]"]').value,
            promo_amount: row.querySelector('[name="received_promo[]"]').value,
            credit_amount: row.querySelector('[name="received_credit[]"]').value,
            transfer_2020: row.querySelector('[name="received_transfer[]"]').value,
            notes: row.querySelector('[name="received_notes[]"]').value,
            contact_name_update: row.querySelector('[name="received_contact_name_update[]"]').value,
        })),
        payments: Array.from(paymentBody.querySelectorAll('tr')).map(row => ({
            payment_type: row.querySelector('[name="payment_type[]"]')?.value || '',
            payment_branch: row.querySelector('[name="payment_branch[]"]')?.value || '',
            item_description: row.querySelector('[name="payment_description[]"]').value,
            payee: row.querySelector('[name="payment_payee[]"]')?.value || '',
            item_date: row.querySelector('[name="payment_date[]"]').value,
            amount: row.querySelector('[name="payment_amount[]"]').value,
            withholding_tax: row.querySelector('[name="payment_wht[]"]').value,
            notes: row.querySelector('[name="payment_notes[]"]').value,
        })),
    };
    localStorage.setItem(draftKey, JSON.stringify(draft));
    appendTotalRows();
    updateAllTotals();
}

function restoreDraft() {
    const saved = localStorage.getItem(draftKey);
    if (!saved) return false;
    try {
        const draft = JSON.parse(saved);
        if (draft.submitted_date) document.querySelector('[name="submitted_date"]').value = draft.submitted_date;
        if (draft.center_id) document.querySelector('[name="center_id"]').value = draft.center_id;
        if (draft.status) document.querySelector('[name="status"]').value = draft.status;
        if (draft.description) document.querySelector('[name="description"]').value = draft.description;
        receivedBody.innerHTML = '';
        paymentBody.innerHTML = '';
        (draft.received || []).forEach(createReceivedRow);
        (draft.payments || []).forEach(createPaymentRow);
        return true;
    } catch (error) {
        localStorage.removeItem(draftKey);
        return false;
    }
}

function exportCsv() {
    removeTotalRows();
    const center = document.querySelector('[name="center_id"] option:checked')?.textContent.trim() || 'branch';
    const reportDate = document.querySelector('[name="submitted_date"]').value || new Date().toISOString().slice(0, 10);
    const escapeCell = value => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const lines = [];
    lines.push(['ประเภท', 'หมวด/รายการ', 'รายละเอียด', 'ลูกค้าบัญชี', 'วันที่', 'ยอดระบบ', 'เก็บเงินต้นทาง', 'เก็บเงินปลายทาง', 'เงินสด', 'รายได้อื่น', 'หัก COD', 'เติมโปร', 'เครดิต', 'โอนบัญชี', 'รวม', 'หมายเหตุ'].map(escapeCell).join(','));
    receivedBody.querySelectorAll('tr').forEach(row => {
        if (row.id === 'received-total-row') return;
        const customerText = row.querySelector('[name="received_customer_id[]"] option:checked')?.textContent.trim() || '';
        lines.push([
            'รับเงิน',
            row.querySelector('[name="received_category[]"]').value,
            row.querySelector('[name="received_description[]"]').value,
            customerText === 'ไม่ลงสมุดลูกค้า' ? '' : customerText,
            row.querySelector('[name="received_date[]"]').value,
            row.querySelector('[name="received_amount[]"]').value,
            row.querySelector('[name="received_origin_collect[]"]').value,
            row.querySelector('[name="received_dest_collect[]"]').value,
            row.querySelector('[name="received_cash[]"]').value,
            row.querySelector('[name="received_other[]"]').value,
            row.querySelector('[name="received_cod[]"]').value,
            row.querySelector('[name="received_promo[]"]').value,
            row.querySelector('[name="received_credit[]"]').value,
            row.querySelector('[name="received_transfer[]"]').value,
            row.querySelector('[name="received_total[]"]').value,
            row.querySelector('[name="received_notes[]"]').value,
        ].map(escapeCell).join(','));
    });
    lines.push('');
    lines.push(['ประเภท', 'รายการ', 'ผู้รับเงิน', 'วันที่', 'จำนวนเงิน', 'หัก ณ ที่จ่าย', 'รวม', 'หมายเหตุ'].map(escapeCell).join(','));
    paymentBody.querySelectorAll('tr').forEach(row => {
        if (row.id === 'payment-total-row') return;
        lines.push([
            row.querySelector('[name="payment_type[]"]')?.value || '',
            row.querySelector('[name="payment_description[]"]').value,
            row.querySelector('[name="payment_payee[]"]')?.value || '',
            row.querySelector('[name="payment_date[]"]').value,
            row.querySelector('[name="payment_amount[]"]').value,
            row.querySelector('[name="payment_wht[]"]').value,
            row.querySelector('[name="payment_total[]"]').value,
            row.querySelector('[name="payment_notes[]"]').value,
        ].map(escapeCell).join(','));
    });
    const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `accounting-${center}-${reportDate}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(link.href);
    appendTotalRows();
    updateAllTotals();
}

document.body.addEventListener('input', event => {
    if (event.target.matches('.compute-received, .compute-origin-collect, .compute-dest-collect, .compute-cash, .compute-other, .compute-cod, .compute-promo, .compute-credit, .compute-transfer, .compute-payment-amount, .compute-payment-wht')) {
        updateAllTotals();
        autosaveDraft();
    }
    if (event.target.closest('#journalForm') && !event.target.matches('[type="file"]')) {
        autosaveDraft();
    }
});

document.body.addEventListener('change', event => {
    const typeSelect = event.target.closest('[name="payment_type[]"]');
    if (typeSelect) {
        if (typeSelect.value === '__add_new__') {
            const name = prompt('ชื่อประเภทรายจ่ายใหม่:');
            if (name && name.trim()) {
                const trimmed = name.trim();
                const types = getCustomPaymentTypes();
                if (!types.includes(trimmed)) { types.push(trimmed); saveCustomPaymentTypes(types); }
                document.querySelectorAll('[name="payment_type[]"]').forEach(s => injectCustomPaymentTypes(s));
                typeSelect.value = trimmed;
            } else {
                typeSelect.value = '';
            }
        }
        updateTypeDeleteBtn(typeSelect.closest('tr'));
    }
    if (event.target.closest('#journalForm') && !event.target.matches('[type="file"]')) {
        autosaveDraft();
    }
});

document.body.addEventListener('click', event => {
    const removeButton = event.target.closest('.remove-row');
    if (removeButton) {
        removeButton.closest('tr')?.remove();
        updateRowNumbers();
        updateAllTotals();
        autosaveDraft();
        return;
    }
    const delTypeBtn = event.target.closest('.del-custom-type');
    if (delTypeBtn) {
        const tr = delTypeBtn.closest('tr');
        const sel = tr?.querySelector('[name="payment_type[]"]');
        const val = sel?.value;
        if (!val) return;
        if (!confirm('ลบประเภท "' + val + '" ออกจากระบบ?')) return;
        const types = getCustomPaymentTypes();
        const idx = types.indexOf(val);
        if (idx !== -1) { types.splice(idx, 1); saveCustomPaymentTypes(types); }
        document.querySelectorAll('[name="payment_type[]"]').forEach(s => { if (s.value === val) s.value = ''; });
        refreshAllPaymentSelects();
        document.querySelectorAll('#paymentBody tr').forEach(r => updateTypeDeleteBtn(r));
        autosaveDraft();
    }
});

addReceivedRowButton.addEventListener('click', () => {
    removeTotalRows();
    createReceivedRow();
    appendTotalRows();
    updateAllTotals();
    autosaveDraft();
});
addPaymentRowButton.addEventListener('click', () => {
    removeTotalRows();
    createPaymentRow();
    appendTotalRows();
    updateAllTotals();
    autosaveDraft();
});
exportCsvButton.addEventListener('click', exportCsv);
clearDraftButton.addEventListener('click', () => {
    removeTotalRows();
    receivedBody.innerHTML = '';
    paymentBody.innerHTML = '';
    localStorage.removeItem(draftKey);
    window.location.reload();
});

searchInput?.addEventListener('input', filterRows);

document.querySelectorAll('[data-tab]').forEach(button => {
    button.addEventListener('click', () => {
        const tab = button.dataset.tab;
        document.querySelectorAll('[data-tab]').forEach(item => {
            item.classList.toggle('btn-active', item === button);
            item.classList.toggle('btn-ghost', item !== button);
        });
        document.querySelectorAll('[data-tab-panel]').forEach(panel => {
            panel.classList.toggle('is-hidden', tab !== 'all' && panel.dataset.tabPanel !== tab);
        });
    });
});

document.addEventListener('DOMContentLoaded', () => {
    initManageTypesModal();
    localStorage.removeItem('journal_draft');
    if (savedSuccessfully || loadedFromDb) {
        localStorage.removeItem(draftKey);
        initialReceivedData.forEach(createReceivedRow);
        initialPaymentData.forEach(createPaymentRow);
    } else {
        const restored = restoreDraft();
        if (!restored) {
            initialReceivedData.forEach(createReceivedRow);
            initialPaymentData.forEach(createPaymentRow);
        }
    }
    appendTotalRows();
    updateAllTotals();
    updateRowNumbers();
    setInterval(autosaveDraft, 7000);
});

window.addEventListener('beforeprint', () => {
    const centerSel = document.querySelector('[name="center_id"]');
    const dateInp   = document.querySelector('[name="submitted_date"]');
    const branchEl  = document.getElementById('printBranchName');
    const dateEl    = document.getElementById('printReportDate');
    const recNoWrap = document.getElementById('printRecordNoWrap');
    const recNoEl   = document.getElementById('printRecordNo');

    if (branchEl && centerSel) {
        const opt = centerSel.options[centerSel.selectedIndex];
        branchEl.textContent = opt && opt.value ? opt.text : '-';
    }
    if (dateEl && dateInp && dateInp.value) {
        const [y, m, d] = dateInp.value.split('-');
        dateEl.textContent = `${d}/${m}/${y}`;
    } else if (dateEl) {
        const now = new Date();
        dateEl.textContent = `${String(now.getDate()).padStart(2,'0')}/${String(now.getMonth()+1).padStart(2,'0')}/${now.getFullYear()}`;
    }
    if (recNoEl && recNoWrap) {
        const recNo = window.JOURNAL_CONFIG.loadedRecordNo || '';
        if (recNo) {
            recNoEl.textContent  = recNo;
            recNoWrap.style.display = '';
        } else {
            recNoWrap.style.display = 'none';
        }
    }
});

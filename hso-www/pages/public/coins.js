'use strict';
document.querySelectorAll('[data-coin-form]').forEach(form => {
    const amount=form.elements.amount, operation=form.elements.operation, output=form.querySelector('[data-coin-preview]');
    const before=BigInt(form.elements.expected_balance.value), max=2000000000000000n;
    const format=n=>n.toLocaleString('vi-VN');
    function preview() {
        amount.setCustomValidity('');
        if (!/^(0|[1-9][0-9]{0,15})$/.test(amount.value)) { output.textContent='Nhập số Coin nguyên, không có dấu phân cách.'; return; }
        const n=BigInt(amount.value), op=operation.value;
        const after=op==='set'?n:op==='credit'?before+n:before-n;
        if (n>max || after<0n || after>max || (n===0n && op!=='set')) {
            output.textContent='Số Coin hoặc số dư dự kiến không hợp lệ.';
            // The server validates the latest locked balance, which may differ from this preview.
            if (n>max || (n===0n && op!=='set')) amount.setCustomValidity('Kiểm tra số Coin đã nhập.');
            return;
        }
        output.textContent=`Dự kiến: ${format(before)} → ${format(after)} Coin (${after-before>=0n?'+':''}${format(after-before)}).`;
    }
    amount.addEventListener('input',preview); operation.addEventListener('change',preview); preview();
});

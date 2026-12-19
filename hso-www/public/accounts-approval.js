'use strict';

const accountBatchForm = document.getElementById('account-batch-selection');
if (accountBatchForm) {
    const selectAllAccounts = document.getElementById('select-account-batch');
    const selectedAccountCount = document.getElementById('account-batch-count');
    const accountChoices = [...document.querySelectorAll('input[form="account-batch-selection"]')];
    const submitButtons = accountBatchForm.querySelectorAll('button[type="submit"]');
    selectAllAccounts.hidden = false;
    selectedAccountCount.hidden = false;

    function updateAccountSelection() {
        const chosen = accountChoices.filter(choice => choice.checked).length;
        selectAllAccounts.checked = chosen === accountChoices.length;
        selectAllAccounts.indeterminate = chosen > 0 && chosen < accountChoices.length;
        selectedAccountCount.textContent = 'Đã chọn ' + chosen;
        for (const button of submitButtons) {
            button.disabled = chosen === 0;
        }
    }

    for (const choice of accountChoices) {
        choice.addEventListener('change', updateAccountSelection);
    }
    selectAllAccounts.addEventListener('change', () => {
        for (const choice of accountChoices) {
            choice.checked = selectAllAccounts.checked;
        }
        updateAccountSelection();
    });
    accountBatchForm.addEventListener('submit', event => {
        if (event.submitter?.value === 'approve' && !window.confirm('Duyệt các tài khoản đã chọn trên trang này?')) {
            event.preventDefault();
        }
    });
    updateAccountSelection();
}

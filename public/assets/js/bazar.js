(function () {
    'use strict';
    var funding = document.querySelector('[data-funding-source]');
    var payerField = document.querySelector('[data-payer-field]');
    var hint = document.querySelector('[data-funding-hint]');

    if (!funding || !payerField) return;

    var payer = payerField.querySelector('select');
    function refresh() {
        var ownMoney = funding.value === 'member';
        payerField.hidden = !ownMoney;
        payer.disabled = !ownMoney;
        payer.required = ownMoney;

        if (hint) {
            hint.textContent = ownMoney
                ? 'Member-funded Bazar: the selected payer gets an automatic Meal Deposit Credit. The shopper remains the logged-in creator.'
                : 'Fund-funded Bazar: Common Bazar Fund decreases. No new Member Deposit Credit is posted. A negative fund balance is allowed.';
        }
    }
    refresh();
    funding.addEventListener('change', refresh);
}());

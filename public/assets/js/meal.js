(function () {
    'use strict';

    function preview(form) {
        var weight = Number(form.dataset.weight);
        var total = 0;

        form.querySelectorAll('[data-meal-row]').forEach(function (row) {
            var own = row.querySelector('[data-own-meal]').value;
            var guestsInput = row.querySelector('[data-guest-count]');
            var guests = Number(guestsInput.value);
            var output = row.querySelector('[data-row-units]');

            if (own === '' && guests === 0) {
                output.textContent = '—';
                return;
            }

            if (own === '' || !Number.isInteger(guests) || guests < 0 || guests > 99) {
                output.textContent = '—';
                return;
            }

            // Preview only: PHP/Mysql handles the authoritative decimal calculation.
            var units = (Number(own) + guests / 2) * weight;
            total += units;
            output.textContent = units.toFixed(5).replace(/\.?0+$/, '');
        });

        var totalElement = form.querySelector('[data-total-units]');
        if (totalElement) {
            totalElement.textContent = total.toFixed(5).replace(/\.?0+$/, '');
        }
    }

    document.querySelectorAll('.meal-attendance-form').forEach(function (form) {
        preview(form);
        form.addEventListener('input', function () { preview(form); });
        form.addEventListener('change', function () { preview(form); });
    });
}());

/* GREENWorld - tour package booking modal (packages.php)
   All package data comes from the data-* attributes the server printed from the
   database. The total shown here is only a preview: the server recalculates it. */
(function () {
    'use strict';

    const form      = document.getElementById('packageBookingForm');
    const modal     = document.getElementById('bookingModal');
    const resultBox = document.getElementById('bookingResult');
    if (!form || !modal) { return; }

    const el = function (id) { return document.getElementById(id); };
    let current = null;   // the package being booked

    function updateTotal() {
        if (!current) { return; }
        const n = parseInt(el('travelers').value, 10) || 1;
        el('displayTravelers').textContent = n;
        el('displayTotalPrice').textContent = EW.money(current.price * n);
    }

    function openFor(btn) {
        current = {
            id: btn.dataset.id,
            title: btn.dataset.title,
            duration: btn.dataset.duration,
            price: parseFloat(btn.dataset.price),
            original: btn.dataset.original ? parseFloat(btn.dataset.original) : 0,
            slots: parseInt(btn.dataset.slots, 10),
            minDate: btn.dataset.minDate,
            maxDate: btn.dataset.maxDate || ''
        };

        form.reset();
        form.style.display = 'block';
        resultBox.style.display = 'none';

        el('packageId').value = current.id;
        el('modalPackageName').textContent = current.title;
        el('modalPackagePrice').textContent = EW.money(current.price);
        el('modalDuration').textContent = current.duration;
        const orig = el('modalOriginalPrice');
        if (current.original > current.price) {
            orig.textContent = EW.money(current.original);
            orig.style.display = 'inline';
        } else {
            orig.style.display = 'none';
        }
        el('displayPricePerPerson').textContent = EW.money(current.price);

        // Date limits come from the package's travel window
        const d = el('travelDate');
        d.min = current.minDate;
        if (current.maxDate) { d.max = current.maxDate; } else { d.removeAttribute('max'); }
        d.value = current.minDate;
        el('dateHint').textContent = current.maxDate
            ? 'Choose a date between ' + current.minDate + ' and ' + current.maxDate
            : '';

        // Travelers limited by free slots (and 20 max)
        const t = el('travelers');
        t.max = Math.min(20, current.slots);
        t.value = 1;
        el('slotsHint').textContent = current.slots + ' slot' + (current.slots === 1 ? '' : 's') + ' available';

        updateTotal();
        EW.openModal('bookingModal');
    }

    document.querySelectorAll('.js-book-package').forEach(function (btn) {
        btn.addEventListener('click', function () { openFor(btn); });
    });
    el('travelers').addEventListener('input', updateTotal);

    form.addEventListener('submit', function (e) {
        e.preventDefault();

        const travelers = parseInt(el('travelers').value, 10);
        if (!el('travelDate').value) { EW.showAlert('error', 'Please choose a travel date.'); return; }
        if (!(travelers >= 1 && travelers <= Math.min(20, current.slots))) {
            EW.showAlert('error', 'Number of travelers must be between 1 and ' + Math.min(20, current.slots) + '.');
            return;
        }

        const btn = form.querySelector('button[type="submit"]');
        const original = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        btn.disabled = true;

        fetch('php/booking.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    EW.reloadOnClose = true;
                    form.style.display = 'none';
                    EW.renderResult(resultBox, 'Booking Confirmed!', data.booking_id, [
                        ['Package', data.details.package],
                        ['Travel date', data.details.date],
                        ['Travelers', String(data.details.travelers)],
                        ['Total price', EW.money(data.details.total)]
                    ]);
                } else if (data.login_required) {
                    window.location.href = 'login.php?next=' + encodeURIComponent('packages.php?book=' + current.id);
                    return;
                } else {
                    EW.showAlert('error', data.message || 'Booking failed. Please try again.');
                }
            })
            .catch(function () { EW.showAlert('error', 'Booking failed. Please try again.'); })
            .then(function () { btn.innerHTML = original; btn.disabled = false; });
    });

    // Coming back from the login page with ?book=ID -> open that package straight away
    const auto = parseInt(modal.dataset.autobook, 10);
    if (auto > 0) {
        const target = document.querySelector('.js-book-package[data-id="' + auto + '"]');
        if (target) { openFor(target); }
    }
})();

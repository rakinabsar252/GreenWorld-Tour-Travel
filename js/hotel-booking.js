/* GREENWorld - hotel booking modal (hotels.php)
   Hotel data comes from the data-* attributes printed from the database.
   Free rooms are asked from php/hotel_availability.php (same rule as the booking
   endpoint). The total shown is a preview: the server recalculates it. */
(function () {
    'use strict';

    const form      = document.getElementById('hotelBookingForm');
    const modal     = document.getElementById('hotelModal');
    const resultBox = document.getElementById('hotelResult');
    if (!form || !modal) { return; }

    const el = function (id) { return document.getElementById(id); };
    let hotel = null;       // hotel being booked
    let avail = null;       // last availability answer {nights, free_rooms}
    let reqId = 0;          // ignore out-of-order answers

    function ymd(d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    function addDays(s, n) {
        const d = new Date(s + 'T00:00:00');
        d.setDate(d.getDate() + n);
        return ymd(d);
    }

    function renderStars(container, rating, reviews) {
        container.textContent = '';
        const stars = document.createElement('div');
        stars.style.color = '#ffc107';
        stars.style.whiteSpace = 'nowrap';   // keep the five stars on one line, even on a phone
        for (let i = 1; i <= 5; i++) {
            const ic = document.createElement('i');
            ic.className = rating >= i - 0.25 ? 'fas fa-star' : (rating >= i - 0.75 ? 'fas fa-star-half-alt' : 'far fa-star');
            stars.appendChild(ic);
        }
        const small = document.createElement('small');
        small.textContent = rating.toFixed(1) + ' (' + reviews + ')';   // same short form as the hotel cards
        container.appendChild(stars);
        container.appendChild(small);
    }

    function setNote(text, ok) {
        const n = el('availNote');
        n.textContent = text;
        n.className = 'avail-note' + (text ? (ok ? ' ok' : ' bad') : '');
    }

    function updateTotals() {
        const rooms = parseInt(el('hotelRooms').value, 10) || 1;
        const nights = avail ? avail.nights : 0;
        el('calcPricePerNight').textContent = EW.money(hotel.price);
        el('calcNights').textContent = nights;
        el('calcRooms').textContent = rooms;
        el('calcTotalPrice').textContent = nights > 0 ? EW.money(hotel.price * nights * rooms) : EW.money(0);
        const g = el('hotelGuests');
        g.max = rooms * 4;
        if (parseInt(g.value, 10) > rooms * 4) { g.value = rooms * 4; }
    }

    function fillRooms(free) {
        const sel = el('hotelRooms');
        const keep = parseInt(sel.value, 10) || 1;
        sel.textContent = '';
        const max = Math.max(1, Math.min(10, free));
        for (let i = 1; i <= max; i++) {
            const o = document.createElement('option');
            o.value = i;
            o.textContent = i + (i === 1 ? ' Room' : ' Rooms');
            sel.appendChild(o);
        }
        sel.value = Math.min(keep, max);
    }

    function checkAvailability() {
        const ci = el('hotelCheckIn').value;
        const co = el('hotelCheckOut').value;
        avail = null;
        el('hotelSubmit').disabled = true;
        if (!ci || !co) { setNote('Choose your dates to see availability and the total price.', true); fillRooms(10); updateTotals(); return; }
        if (co <= ci) { setNote('Check-out date must be after check-in date.', false); updateTotals(); return; }

        const mine = ++reqId;
        const url = 'php/hotel_availability.php?hotel_id=' + encodeURIComponent(hotel.id)
                  + '&check_in=' + encodeURIComponent(ci) + '&check_out=' + encodeURIComponent(co);
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (mine !== reqId) { return; }
                if (!d.success) { setNote(d.message, false); updateTotals(); return; }
                avail = d;
                hotel.price = d.price_per_night;     // always the live database price
                if (d.free_rooms < 1) {
                    setNote('Sorry, no rooms are available for those dates.', false);
                    fillRooms(1);
                } else {
                    setNote(d.free_rooms + ' room' + (d.free_rooms === 1 ? '' : 's') + ' available for ' + d.nights + ' night' + (d.nights === 1 ? '' : 's') + '.', true);
                    fillRooms(d.free_rooms);
                    el('hotelSubmit').disabled = false;
                }
                updateTotals();
            })
            .catch(function () { if (mine === reqId) { setNote('Could not check availability. Please try again.', false); } });
    }

    function openFor(btn) {
        hotel = {
            id: btn.dataset.id,
            name: btn.dataset.name,
            location: btn.dataset.location,
            roomType: btn.dataset.roomType,
            price: parseFloat(btn.dataset.price),
            rating: parseFloat(btn.dataset.rating),
            reviews: parseInt(btn.dataset.reviews, 10) || 0,
            facilities: (btn.dataset.facilities || '').split(',').filter(Boolean)
        };

        form.reset();
        form.style.display = 'block';
        resultBox.style.display = 'none';

        el('hotelId').value = hotel.id;
        el('modalHotelName').textContent = hotel.name;
        el('modalHotelLocation').textContent = hotel.location;
        el('modalRoomType').textContent = '(' + hotel.roomType + ' room)';
        el('modalHotelPrice').textContent = EW.money(hotel.price);
        renderStars(el('modalHotelRating'), hotel.rating, hotel.reviews);

        const fac = el('amenitiesDisplay');
        fac.textContent = '';
        hotel.facilities.forEach(function (f) {
            const s = document.createElement('span');
            s.textContent = f;
            fac.appendChild(s);
        });

        const today = modal.dataset.today;
        const ci = el('hotelCheckIn'), co = el('hotelCheckOut');
        ci.min = today;
        co.min = addDays(today, 1);
        ci.value = modal.dataset.checkin || '';
        co.value = modal.dataset.checkout || '';
        if (ci.value) { co.min = addDays(ci.value, 1); }
        el('hotelGuests').value = Math.min(parseInt(modal.dataset.guests, 10) || 2, 4);

        fillRooms(10);
        checkAvailability();
        EW.openModal('hotelModal');
    }

    document.querySelectorAll('.js-book-hotel').forEach(function (b) {
        b.addEventListener('click', function () { openFor(b); });
    });
    el('hotelCheckIn').addEventListener('change', function () {
        const ci = el('hotelCheckIn').value;
        if (ci) {
            el('hotelCheckOut').min = addDays(ci, 1);
            if (el('hotelCheckOut').value && el('hotelCheckOut').value <= ci) { el('hotelCheckOut').value = addDays(ci, 1); }
        }
        checkAvailability();
    });
    el('hotelCheckOut').addEventListener('change', checkAvailability);
    el('hotelRooms').addEventListener('change', updateTotals);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!avail || avail.free_rooms < 1) { EW.showAlert('error', 'Please choose dates with available rooms.'); return; }

        const btn = el('hotelSubmit');
        const original = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        btn.disabled = true;

        const ci = el('hotelCheckIn').value, co = el('hotelCheckOut').value;
        fetch('php/hotel_booking.php', { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    EW.reloadOnClose = true;
                    form.style.display = 'none';
                    EW.renderResult(resultBox, 'Hotel Booking Confirmed!', data.booking_id, [
                        ['Hotel', data.details.hotel],
                        ['Check-in', ci],
                        ['Check-out', co],
                        ['Nights', String(data.details.nights)],
                        ['Rooms', String(data.details.rooms)],
                        ['Total price', EW.money(data.details.total)]
                    ]);
                } else if (data.login_required) {
                    window.location.href = 'login.php?next=' + encodeURIComponent('hotels.php?book=' + hotel.id);
                    return;
                } else {
                    EW.showAlert('error', data.message || 'Booking failed. Please try again.');
                    checkAvailability();   // availability may have just changed
                }
            })
            .catch(function () { EW.showAlert('error', 'Booking failed. Please try again.'); })
            .then(function () { btn.innerHTML = original; if (avail && avail.free_rooms > 0) { btn.disabled = false; } });
    });

    // Coming back from the login page with ?book=ID -> open that hotel straight away
    const auto = parseInt(modal.dataset.autobook, 10);
    if (auto > 0) {
        const target = document.querySelector('.js-book-hotel[data-id="' + auto + '"]');
        if (target) { openFor(target); }
    }
})();

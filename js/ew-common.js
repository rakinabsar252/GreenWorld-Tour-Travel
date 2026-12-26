/* GREENWorld - helpers shared by the booking modals (packages.php / hotels.php) */
(function () {
    'use strict';

    window.EW = window.EW || {};

    // Format a number as Bangladeshi Taka, e.g. 1234 -> "৳1,234"
    EW.money = function (n) {
        n = Number(n) || 0;
        return '\u09F3' + n.toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
    };

    // Toast message. Uses textContent, so server text can never inject HTML.
    EW.showAlert = function (type, message) {
        const old = document.querySelector('.custom-alert');
        if (old) { old.remove(); }
        const box = document.createElement('div');
        box.className = 'custom-alert alert-' + (type === 'success' ? 'success' : 'error');
        const text = document.createElement('span');
        text.textContent = message;
        const close = document.createElement('button');
        close.type = 'button';
        close.textContent = '\u00D7';
        close.addEventListener('click', function () { box.remove(); });
        box.appendChild(text);
        box.appendChild(close);
        document.body.appendChild(box);
        setTimeout(function () { box.remove(); }, 6000);
    };

    // Open / close a modal by id
    EW.openModal = function (id) {
        document.getElementById(id).style.display = 'flex';
        document.body.style.overflow = 'hidden';
    };
    EW.closeModal = function (id) {
        document.getElementById(id).style.display = 'none';
        document.body.style.overflow = 'auto';
        // A booking was just made: refresh so the card behind the modal shows the new slots/rooms
        if (EW.reloadOnClose) {
            EW.reloadOnClose = false;
            try { window.location.reload(); } catch (e) { /* ignore */ }
        }
    };

    // Build the "confirmation" panel from [label, value] rows (all textContent)
    EW.renderResult = function (container, title, bookingId, rows) {
        container.textContent = '';
        const tick = document.createElement('div');
        tick.className = 'tick';
        tick.innerHTML = '<i class="fas fa-check-circle"></i>';
        const h = document.createElement('h3');
        h.textContent = title;
        const p = document.createElement('p');
        p.textContent = 'Your booking ID is #' + bookingId + '. Status: Pending (we will confirm it shortly).';
        const dl = document.createElement('dl');
        rows.forEach(function (r) {
            const d = document.createElement('div');
            const a = document.createElement('span');
            const b = document.createElement('span');
            a.textContent = r[0];
            b.textContent = r[1];
            d.appendChild(a);
            d.appendChild(b);
            dl.appendChild(d);
        });
        const link = document.createElement('a');
        link.href = 'dashboard.php';
        link.className = 'btn-primary';
        link.innerHTML = '<i class="fas fa-list"></i> View My Bookings';
        container.appendChild(tick);
        container.appendChild(h);
        container.appendChild(p);
        container.appendChild(dl);
        container.appendChild(link);
        container.style.display = 'block';
    };

    // Close any modal when its dark background or Esc is used
    document.addEventListener('click', function (e) {
        if (e.target.classList && e.target.classList.contains('modal')) {
            EW.closeModal(e.target.id);
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal').forEach(function (m) {
                if (m.style.display === 'flex') { EW.closeModal(m.id); }
            });
        }
    });
})();

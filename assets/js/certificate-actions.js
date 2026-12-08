/**
 * DisNaija – certificate "Send" button handler (Super Admin / State Admin).
 *
 * Markup:
 *   <button class="cert-send-btn" data-id="SERVICE_ID" data-name="Business name">Send</button>
 * Download buttons are plain links to /admin/certificate.php?action=download&service_id=ID
 */
(function () {
    'use strict';

    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function notify(success, message) {
        if (window.Swal) {
            Swal.fire({ icon: success ? 'success' : 'error', title: success ? 'Certificate sent' : 'Not sent', text: message });
        } else {
            alert(message);
        }
    }

    function send(serviceId, targets, button) {
        var body = new URLSearchParams();
        body.append('action', 'send');
        body.append('service_id', serviceId);
        targets.forEach(function (t) { body.append('targets[]', t); });

        var original = button ? button.innerHTML : '';
        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        }

        return fetch('/admin/certificate.php', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (data) { notify(!!data.success, data.message || 'Done'); })
            .catch(function () { notify(false, 'Network error – please try again.'); })
            .finally(function () {
                if (button) {
                    button.disabled = false;
                    button.innerHTML = original;
                }
            });
    }

    document.addEventListener('click', function (e) {
        var button = e.target.closest('.cert-send-btn');
        if (!button) {
            return;
        }
        e.preventDefault();

        var serviceId = button.dataset.id;
        var name = button.dataset.name || 'this facility';

        if (!window.Swal) {
            if (confirm('Send the certificate for ' + name + ' to the Facility Operator and State Administrators?')) {
                send(serviceId, ['owner', 'state'], button);
            }
            return;
        }

        Swal.fire({
            title: 'Send certificate',
            html:
                '<p class="mb-3">Send the certificate for <b>' + escapeHtml(name) + '</b> to:</p>' +
                '<div class="text-start d-inline-block">' +
                '<label class="d-block mb-2"><input type="checkbox" id="certToOwner" checked> Facility Operator (business owner)</label>' +
                '<label class="d-block"><input type="checkbox" id="certToState" checked> State Administrators</label>' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: 'Send',
            preConfirm: function () {
                var targets = [];
                if (document.getElementById('certToOwner').checked) targets.push('owner');
                if (document.getElementById('certToState').checked) targets.push('state');
                if (!targets.length) {
                    Swal.showValidationMessage('Choose at least one recipient');
                    return false;
                }
                return targets;
            }
        }).then(function (result) {
            if (result.isConfirmed) {
                send(serviceId, result.value, button);
            }
        });
    });
})();

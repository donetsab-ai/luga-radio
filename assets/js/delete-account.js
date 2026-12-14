(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var root = document.body.getAttribute('data-site-root') || '/';
        var status = document.getElementById('account-delete-status');
        var identity = document.getElementById('account-delete-identity');
        var form = document.getElementById('account-delete-form');
        var signIn = document.getElementById('account-delete-signin');
        var success = document.getElementById('account-delete-success');
        var token = '';

        try {
            token = localStorage.getItem('lradio_token') || '';
        } catch (error) { }

        function setStatus(message, state) {
            status.className = 'form-status' + (state ? ' is-' + state : '');
            status.textContent = message;
        }

        function request(method, body, callback) {
            var xhr = new XMLHttpRequest();
            xhr.open(method, root + 'profile.php' + (method === 'POST' ? '?action=delete' : ''), true);
            xhr.setRequestHeader('Authorization', 'Bearer ' + token);
            if (body !== null) {
                xhr.setRequestHeader('Content-Type', 'application/json; charset=utf-8');
            }
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) {
                    return;
                }
                var data = null;
                try {
                    data = JSON.parse(xhr.responseText);
                } catch (error) { }
                callback(xhr.status, data);
            };
            xhr.onerror = function () {
                callback(0, null);
            };
            xhr.send(body === null ? null : JSON.stringify(body));
        }

        function showSignIn() {
            form.hidden = true;
            signIn.hidden = false;
            setStatus('A valid signed-in session is required.', 'error');
        }

        function clearAccountSession(username) {
            try {
                localStorage.removeItem('lradio_token');
                localStorage.removeItem('lradio_user');
                localStorage.removeItem('lradio_level');
                localStorage.removeItem('lradio_avatar_version');
                localStorage.removeItem('lradio_admin_guest_seen_' + username);
                localStorage.removeItem('lradio_admin_chat_seen_' + username);
            } catch (error) { }
        }

        if (!token) {
            showSignIn();
            return;
        }

        request('GET', null, function (code, data) {
            if (code === 401) {
                showSignIn();
                return;
            }
            if (code < 200 || code >= 300 || !data || !data.username) {
                setStatus('Your account could not be verified. Reload this page and try again.', 'error');
                return;
            }
            identity.hidden = false;
            identity.textContent = 'Signed in as ' + data.username;
            form.hidden = false;
            setStatus('');
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var currentPassword = form.elements.current_password.value;
            var confirmation = form.elements.confirmation.value.trim();
            var button = form.querySelector('button[type="submit"]');

            if (confirmation !== 'DELETE') {
                setStatus('Type DELETE exactly to confirm account removal.', 'error');
                return;
            }
            if (!currentPassword) {
                setStatus('Enter your current password to continue.', 'error');
                return;
            }

            button.disabled = true;
            setStatus('Deleting your account…');
            request('POST', {
                current_password: currentPassword,
                confirmation: confirmation
            }, function (code, data) {
                if (code >= 200 && code < 300 && data && data.deleted) {
                    clearAccountSession(identity.textContent.replace(/^Signed in as /, ''));
                    form.hidden = true;
                    identity.hidden = true;
                    status.hidden = true;
                    success.hidden = false;
                    return;
                }
                button.disabled = false;
                if (code === 401) {
                    showSignIn();
                    return;
                }
                if (data && data.error === 'current_password_incorrect') {
                    setStatus('The current password is incorrect.', 'error');
                } else {
                    setStatus('Your account could not be deleted. Please try again later.', 'error');
                }
            });
        });
    });
}());
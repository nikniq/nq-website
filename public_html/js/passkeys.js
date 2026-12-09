/* Passkeys (WebAuthn) for the portal: sign-in on /login, add on /profile. */
(function () {
  var pk = window.PublicKeyCredential;
  var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content;
  var enc = function (buf) { return btoa(String.fromCharCode.apply(null, new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
  var dec = function (s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '='; return Uint8Array.from(atob(s), function (c) { return c.charCodeAt(0); }); };
  var post = function (url, body) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw new Error(j.message || 'Error'); return j; }); });
  };
  var show = function (el, msg) { if (el) { el.textContent = msg || ''; el.hidden = !msg; } };

  document.querySelectorAll('[data-passkey-unsupported]').forEach(function (el) { el.hidden = !!pk; });
  if (!pk) { document.querySelectorAll('[data-passkey-login],[data-passkey-add]').forEach(function (el) { el.hidden = true; }); return; }

  // Sign in
  var loginBtn = document.querySelector('[data-passkey-login]');
  var loginErr = document.querySelector('[data-passkey-error]');
  var conditionalAbort = null;
  var signIn = function (conditional) {
    return post(loginBtn.dataset.options).then(function (o) {
      var opts = { publicKey: { challenge: dec(o.challenge), rpId: o.rpId, allowCredentials: [], userVerification: o.userVerification, timeout: o.timeout } };
      if (conditional) { conditionalAbort = new AbortController(); opts.mediation = 'conditional'; opts.signal = conditionalAbort.signal; }
      return navigator.credentials.get(opts);
    }).then(function (c) {
      if (!c) return;
      return post(loginBtn.dataset.url, {
        id: c.id, clientDataJSON: enc(c.response.clientDataJSON), authenticatorData: enc(c.response.authenticatorData),
        signature: enc(c.response.signature), userHandle: c.response.userHandle ? enc(c.response.userHandle) : null
      }).then(function (j) { window.location = j.redirect; });
    });
  };
  if (loginBtn) {
    loginBtn.hidden = false;
    loginBtn.addEventListener('click', function () {
      show(loginErr, '');
      if (conditionalAbort) conditionalAbort.abort();
      signIn(false).catch(function (e) { if (e.name !== 'NotAllowedError' && e.name !== 'AbortError') show(loginErr, e.message); });
    });
    // Offer saved passkeys in the email field's autofill where the browser supports it.
    if (pk.isConditionalMediationAvailable) {
      pk.isConditionalMediationAvailable().then(function (ok) {
        if (ok) signIn(true).catch(function () { /* autofill offer only: the button reports errors */ });
      });
    }
  }

  // Add a passkey
  var addBtn = document.querySelector('[data-passkey-add]');
  var addErr = document.querySelector('[data-passkey-add-error]');
  if (addBtn) {
    addBtn.hidden = false;
    addBtn.addEventListener('click', function () {
      show(addErr, ''); addBtn.disabled = true;
      post(addBtn.dataset.options).then(function (o) {
        o.challenge = dec(o.challenge); o.user.id = dec(o.user.id);
        o.excludeCredentials = o.excludeCredentials.map(function (c) { return { type: c.type, id: dec(c.id) }; });
        return navigator.credentials.create({ publicKey: o });
      }).then(function (c) {
        var r = c.response;
        if (!r.getPublicKey || !r.getAuthenticatorData) throw new Error(addBtn.dataset.oldBrowser);
        return post(addBtn.dataset.url, {
          id: c.id, clientDataJSON: enc(r.clientDataJSON), authenticatorData: enc(r.getAuthenticatorData()),
          publicKey: enc(r.getPublicKey()), publicKeyAlgorithm: r.getPublicKeyAlgorithm(),
          transports: r.getTransports ? r.getTransports() : []
        });
      }).then(function () { window.location.hash = 'passkeys'; window.location.reload(); })
        .catch(function (e) {
          addBtn.disabled = false;
          if (e.name === 'InvalidStateError') show(addErr, addBtn.dataset.exists);
          else if (e.name !== 'NotAllowedError' && e.name !== 'AbortError') show(addErr, e.message);
        });
    });
  }
})();

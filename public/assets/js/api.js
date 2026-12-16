'use strict';

// Shared API helper. Load it before the page's own script.
//   const me = await Api.me();                 // redirects to login if not logged in
//   const zones = await Api.get('api/zones.php');
//   await Api.post('api/zones.php', { name: 'Room 303' });
// A failed call throws an Error with .message (safe to show) and .status.
const Api = (() => {
  let csrfToken = null;

  async function send(method, url, body) {
    const headers = { Accept: 'application/json' };
    if (method !== 'GET') {
      if (csrfToken === null) await session();
      headers['X-CSRF-Token'] = csrfToken;
      headers['Content-Type'] = 'application/json';
    }

    let response;
    let result;
    try {
      response = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
      });
      result = await response.json();
    } catch {
      throw Object.assign(new Error('Cannot reach the server. Try again.'), { status: 0 });
    }
    if (!result.ok) {
      throw Object.assign(new Error(result.error), { status: response.status });
    }
    if (result.data && result.data.csrf_token) csrfToken = result.data.csrf_token;
    return result.data;
  }

  // { user: {...} or null, csrf_token, super_admin_exists }
  function session() {
    return send('GET', 'api/auth/me.php');
  }

  // The logged-in user. Sends the browser to the login page if there is none.
  async function me() {
    const { user } = await session();
    if (!user) {
      window.location.replace('login.html');
      return new Promise(() => {}); // stop the page while the browser leaves
    }
    return user;
  }

  return {
    session,
    me,
    get: (url) => send('GET', url),
    post: (url, body) => send('POST', url, body),
    put: (url, body) => send('PUT', url, body),
    patch: (url, body) => send('PATCH', url, body),
    delete: (url) => send('DELETE', url),
  };
})();

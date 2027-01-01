import {mountAdmin} from './admin.mjs';

export function createHttpRequest(endpoint, csrf) {
  return async (action, body = {}) => {
    const url = new URL(endpoint, window.location.href);
    if (url.origin !== window.location.origin) throw new Error('Invalid API origin');
    url.searchParams.set('action', action);
    const read = action === 'catalog' || action === 'detail' || action === 'graphics';
    if (read) for (const [key, value] of Object.entries(body)) url.searchParams.set(key, String(value));
    // Bound read requests only; never retry or time out a mutation automatically.
    const controller = read ? new AbortController() : null;
    const timer = controller ? setTimeout(() => controller.abort(), 30000) : null;
    try {
    const response = await fetch(url, {
      ...(controller ? {signal:controller.signal} : {}),
      method: read ? 'GET' : 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      redirect: 'error',
      headers: read ? {'Accept':'application/json'} : {'Accept':'application/json','Content-Type':'application/json','X-CSRF-Token':csrf},
      ...(read ? {} : {body:JSON.stringify(body)})
    });
    return {status:response.status,body:await response.json()};
    } finally {
      if (timer !== null) clearTimeout(timer);
    }
  };
}

export function startAdmin(root, endpoint, csrf) {
  return mountAdmin(root, createHttpRequest(endpoint, csrf));
}

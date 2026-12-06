// Pembungkus fetch untuk endpoint JSON (/ajax/*): sesi + CSRF (cookie XSRF-TOKEN) sudah ditangani Laravel.

export class ApiError extends Error {
    constructor(message, status, data) {
        super(message);
        this.status = status;
        this.data = data;
    }
}

const isZh = () => document.documentElement.lang === 'zh';

function xsrfToken() {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

async function request(method, url, body, isForm = false) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrfToken(),
    };
    if (body && !isForm) headers['Content-Type'] = 'application/json';

    let res;
    try {
        res = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
        });
    } catch {
        throw new ApiError(isZh() ? '无法连接到服务器，请检查网络连接。' : 'Could not connect to the server. Check your connection.', 0, null);
    }

    let data = null;
    try {
        data = await res.json();
    } catch {
        /* respons bukan JSON */
    }

    if (!res.ok) {
        if (res.status === 401 || res.status === 419) {
            window.location.href = '/login';
        }
        let message = data?.message;
        if (data?.errors) {
            const first = Object.values(data.errors).flat()[0];
            if (first) message = first;
        }
        throw new ApiError(message || (isZh() ? `请求失败（${res.status}）` : `Request failed (${res.status})`), res.status, data);
    }
    return data;
}

export const get = (url) => request('GET', url);
export const post = (url, body = {}) => request('POST', url, body);
export const upload = (url, formData) => request('POST', url, formData, true);

/** { a: 1, b: '' } -> "?a=1" (nilai kosong dibuang). */
export function qs(params) {
    const p = new URLSearchParams();
    for (const [k, v] of Object.entries(params ?? {})) {
        if (v !== undefined && v !== null && v !== '') p.set(k, String(v));
    }
    const s = p.toString();
    return s ? `?${s}` : '';
}

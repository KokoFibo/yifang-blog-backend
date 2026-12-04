// Format tampilan umum. Waktu dari server berupa ISO 8601 (UTC); tanggal artikel berupa "YYYY-MM-DD".
const pad = (n) => String(n).padStart(2, '0');

function toDate(value) {
    if (!value) return null;
    const d = new Date(value.length <= 10 ? `${value}T00:00:00Z` : value);
    return Number.isNaN(d.getTime()) ? null : d;
}

/** "2026-11-25" / ISO -> "25 Nov 2026" */
export function fmtDate(value) {
    const d = toDate(value);
    if (!d) return value || '—';
    return d.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: value.length <= 10 ? 'UTC' : undefined,
    });
}

export function fmtDateTime(value) {
    const d = toDate(value);
    if (!d) return value || '—';
    return `${d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export function timeAgo(value) {
    const d = toDate(value);
    if (!d) return value || '—';
    const s = Math.max(0, Math.round((Date.now() - d.getTime()) / 1000));
    if (s < 60) return 'baru saja';
    if (s < 3600) return `${Math.floor(s / 60)} menit lalu`;
    if (s < 86400) return `${Math.floor(s / 3600)} jam lalu`;
    if (s < 86400 * 7) return `${Math.floor(s / 86400)} hari lalu`;
    return fmtDate(value);
}

export function bytes(n) {
    if (!n) return '—';
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${Math.round(n / 1024)} KB`;
    return `${(n / 1024 / 1024).toFixed(1)} MB`;
}

/** Tanggal hari ini menurut zona waktu WIB, "YYYY-MM-DD". */
export const todayISO = () => new Date(Date.now() + 7 * 3600 * 1000).toISOString().slice(0, 10);

export const actionLabel = {
    login: 'Masuk',
    'post.create': 'Membuat artikel',
    'post.update': 'Mengubah artikel',
    'post.publish': 'Menerbitkan artikel',
    'post.unpublish': 'Membatalkan terbit',
    'post.delete': 'Menghapus artikel',
    'category.create': 'Menambah kategori',
    'category.update': 'Mengubah kategori',
    'category.delete': 'Menghapus kategori',
    'media.upload': 'Mengunggah gambar',
    'media.delete': 'Menghapus gambar',
    'user.create': 'Menambah pengguna',
    'user.update': 'Mengubah pengguna',
    'user.delete': 'Menghapus pengguna',
    'user.password_reset': 'Mengatur password pengguna',
    'password.change': 'Mengganti password',
    'password.reset': 'Reset password via email',
    'profile.update': 'Mengubah profil',
    'role.create': 'Menambah peran',
    'role.update': 'Mengubah peran',
    'role.delete': 'Menghapus peran',
    'site.rebuild': 'Membangun ulang situs',
    'ai.translate': 'Terjemahan AI',
    'import.blog': 'Impor blog',
};

/** Ikon PrimeIcons untuk jenis aksi (untuk linimasa aktivitas). */
export function actionIcon(action) {
    const group = String(action).split('.')[0];
    return (
        {
            login: 'pi-sign-in',
            post: 'pi-file-edit',
            category: 'pi-tags',
            media: 'pi-image',
            user: 'pi-user',
            role: 'pi-shield',
            password: 'pi-key',
            profile: 'pi-id-card',
            site: 'pi-cloud-upload',
            ai: 'pi-sparkles',
        }[group] ?? 'pi-circle'
    );
}

const ENT = { amp: '&', lt: '<', gt: '>', quot: '"', nbsp: ' ', '#39': "'" };

/** HTML artikel -> teks polos, paragraf dipisah baris kosong (hitung kata & deskripsi otomatis). */
export function htmlToText(html) {
    return String(html ?? '')
        .replace(/<\/(p|h[1-6]|li|tr|blockquote|ul|ol|table)>/gi, '$&\n\n')
        .replace(/<br\s*\/?>/gi, '\n')
        .replace(/<[^>]+>/g, '')
        .replace(/&(amp|lt|gt|quot|nbsp|#39);/g, (_m, e) => ENT[e] ?? '')
        .replace(/[ \t]+/g, ' ')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

export const isAscii = (s) => /^[A-Za-z0-9-]+$/.test(s);

/** Gambar lama "/images/..." tinggal di situs publik; pratinjau memakai URL absolut situs tersebut. */
export function previewUrl(url, frontendUrl) {
    return url && url.startsWith('/images/') ? `${frontendUrl}${url}` : url;
}

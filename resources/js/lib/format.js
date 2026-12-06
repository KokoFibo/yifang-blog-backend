// Format tampilan umum. Waktu dari server berupa ISO 8601 (UTC); tanggal artikel berupa "YYYY-MM-DD".
const pad = (n) => String(n).padStart(2, '0');
const uiLocale = () => (typeof document !== 'undefined' && document.documentElement.lang === 'zh' ? 'zh-CN' : 'en-US');

function toDate(value) {
    if (!value) return null;
    const d = new Date(value.length <= 10 ? `${value}T00:00:00Z` : value);
    return Number.isNaN(d.getTime()) ? null : d;
}

/** "2026-11-25" / ISO -> "25 Nov 2026" */
export function fmtDate(value) {
    const d = toDate(value);
    if (!d) return value || '—';
    return d.toLocaleDateString(uiLocale(), {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: value.length <= 10 ? 'UTC' : undefined,
    });
}

export function fmtDateTime(value) {
    const d = toDate(value);
    if (!d) return value || '—';
    return `${d.toLocaleDateString(uiLocale(), { day: '2-digit', month: 'short', year: 'numeric' })} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export function timeAgo(value) {
    const d = toDate(value);
    if (!d) return value || '—';
    const s = Math.max(0, Math.round((Date.now() - d.getTime()) / 1000));
    const zh = uiLocale() === 'zh-CN';
    if (s < 60) return zh ? '刚刚' : 'just now';
    if (s < 3600) return zh ? `${Math.floor(s / 60)} 分钟前` : `${Math.floor(s / 60)} min ago`;
    if (s < 86400) return zh ? `${Math.floor(s / 3600)} 小时前` : `${Math.floor(s / 3600)} hr ago`;
    if (s < 86400 * 7) return zh ? `${Math.floor(s / 86400)} 天前` : `${Math.floor(s / 86400)} days ago`;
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

const actionLabels = {
    en: {
        login: 'Signed in',
        'post.create': 'Created article',
        'post.update': 'Updated article',
        'post.publish': 'Published article',
        'post.unpublish': 'Unpublished article',
        'post.delete': 'Deleted article',
        'post.restore': 'Restored article',
        'post.purge': 'Permanently deleted article',
        'category.create': 'Created category',
        'category.update': 'Updated category',
        'category.delete': 'Deleted category',
        'media.upload': 'Uploaded image',
        'media.delete': 'Deleted image',
        'media.restore': 'Restored image',
        'media.purge': 'Permanently deleted image',
        'user.create': 'Created user',
        'user.update': 'Updated user',
        'user.delete': 'Deleted user',
        'user.password_reset': 'Reset user password',
        'password.change': 'Changed password',
        'password.reset': 'Reset password by email',
        'profile.update': 'Updated profile',
        'role.create': 'Created role',
        'role.update': 'Updated role',
        'role.delete': 'Deleted role',
        'site.rebuild': 'Rebuilt site',
        'ai.translate': 'AI translation',
        'import.blog': 'Imported blog',
    },
    zh: {
        login: '已登录',
        'post.create': '创建文章',
        'post.update': '更新文章',
        'post.publish': '发布文章',
        'post.unpublish': '取消发布文章',
        'post.delete': '删除文章',
        'post.restore': '恢复文章',
        'post.purge': '永久删除文章',
        'category.create': '创建分类',
        'category.update': '更新分类',
        'category.delete': '删除分类',
        'media.upload': '上传图片',
        'media.delete': '删除图片',
        'media.restore': '恢复图片',
        'media.purge': '永久删除图片',
        'user.create': '创建用户',
        'user.update': '更新用户',
        'user.delete': '删除用户',
        'user.password_reset': '重置用户密码',
        'password.change': '更改密码',
        'password.reset': '通过邮箱重置密码',
        'profile.update': '更新资料',
        'role.create': '创建角色',
        'role.update': '更新角色',
        'role.delete': '删除角色',
        'site.rebuild': '重新构建网站',
        'ai.translate': 'AI 翻译',
        'import.blog': '导入博客',
    },
};

export const actionLabel = (action) => actionLabels[uiLocale() === 'zh-CN' ? 'zh' : 'en'][action] ?? action;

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

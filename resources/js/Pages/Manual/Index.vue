<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import PageHeader from '@/Components/PageHeader.vue';
import { usePermission } from '@/composables/usePermission';
import { useI18n } from '@/lib/i18n';

const page = usePage();
const { can, canAny } = usePermission();
const { t } = useI18n();
const query = ref('');
const roleName = computed(() => page.props.auth.user.role_name);
const isDeveloper = computed(() => page.props.auth.user.is_developer);

const sections = computed(() => [
    {
        id: 'start',
        icon: 'pi-compass',
        title: t('Start here'),
        intro: t('Use the sidebar to open the areas available to your role. Actions you cannot perform will not be shown.'),
        points: [
            t('The dashboard summarizes published articles, drafts, media, and recent activity.'),
            t('Your role and permissions determine which menus and buttons are available.'),
        ],
        show: true,
    },
    {
        id: 'articles',
        icon: 'pi-file-edit',
        title: t('Write and edit articles'),
        intro: t('Open Articles to review existing content or create a new English or Chinese article.'),
        points: [
            t('Fill in the title, slug, publication date, categories, cover, and article body.'),
            t('Use the visual editor for bold, italic, colors, tables, links, and images.'),
            t('Save as draft when the article is not ready to be published.'),
            t('Use Preview to inspect the current form before saving or publishing.'),
        ],
        link: { href: '/posts', label: t('Open articles') },
        show: canAny(['posts.create', 'posts.edit_own', 'posts.edit_all', 'posts.view_all']),
    },
    {
        id: 'translation',
        icon: 'pi-language',
        title: t('English and Chinese pair'),
        intro: t('Articles with the same translation key are connected as one bilingual pair.'),
        points: [
            t('Open the other language from the language button in the article editor.'),
            t('Categories and image fields automatically synchronize to the paired article.'),
            t('Bold, italic, colors, tables, formatting, and body images also synchronize while each language keeps its own text.'),
            t('Title, description, slug, body text, publication status, and dates remain independent.'),
        ],
        show: canAny(['posts.create', 'posts.edit_own', 'posts.edit_all']),
    },
    {
        id: 'drafts',
        icon: 'pi-save',
        title: t('Drafts and unsaved changes'),
        intro: t('The editor warns when changes have not been saved.'),
        points: [
            t('The Unsaved draft indicator remains visible until saving succeeds.'),
            t('Leaving the page with unsaved changes opens a confirmation dialog.'),
            t('Save draft keeps the article private from the public website.'),
        ],
        show: canAny(['posts.create', 'posts.edit_own', 'posts.edit_all']),
    },
    {
        id: 'publish',
        icon: 'pi-send',
        title: t('Publishing content'),
        intro: t('Publishing or unpublishing requires the corresponding permission.'),
        points: [
            t('Review the article preview before publishing.'),
            t('After publishing, the public website may need to be rebuilt.'),
            t('Use Publish site when a rebuild command has been configured.'),
        ],
        link: { href: '/', label: t('Open dashboard') },
        show: can('posts.publish'),
    },
    {
        id: 'categories',
        icon: 'pi-tags',
        title: t('Manage categories'),
        intro: t('Categories are stored as one record containing both English and Chinese names.'),
        points: [
            t('Changing a category name updates both connected language articles.'),
            t('Use unique, descriptive category names and avoid duplicates.'),
            t('A category still used by articles cannot be deleted until it is detached.'),
        ],
        link: { href: '/categories', label: t('Open categories') },
        show: can('categories.manage'),
    },
    {
        id: 'media',
        icon: 'pi-images',
        title: t('Media library'),
        intro: t('Use Media to review uploaded images, update alt text, or remove unused files.'),
        points: [
            t('Images used by articles are protected from accidental deletion.'),
            t('Uploading from the article editor uses the editor image size automatically.'),
            t('Use meaningful alt text for accessibility and SEO.'),
        ],
        link: { href: '/media', label: t('Open media') },
        show: canAny(['media.upload', 'media.manage']),
    },
    {
        id: 'users',
        icon: 'pi-users',
        title: t('Manage users'),
        intro: t('User management follows the role hierarchy.'),
        points: [
            t('You can create or manage only roles below your own level.'),
            t('Super Admin can manage Admin, Editor, and Author. Admin can manage Editor and Author.'),
            t('Accounts cannot be deleted when they are required to keep full administrative access.'),
        ],
        link: { href: '/users', label: t('Open users') },
        show: can('users.manage'),
    },
    {
        id: 'roles',
        icon: 'pi-shield',
        title: t('Roles and permissions'),
        intro: t('Custom roles can be configured from the available permission groups.'),
        points: [
            t('Review permissions carefully before assigning a role to a user.'),
            t('Developer and Super Admin always have full permissions.'),
        ],
        link: { href: '/roles', label: t('Open roles') },
        show: can('roles.manage'),
    },
    {
        id: 'activity',
        icon: 'pi-history',
        title: t('Activity log'),
        intro: t('The activity log records important content, account, and site actions.'),
        points: [
            t('Filter by user, action, or summary when investigating a change.'),
            t('Activity records are read-only.'),
        ],
        link: { href: '/activity', label: t('Open activity') },
        show: can('audit.view'),
    },
    {
        id: 'account',
        icon: 'pi-user',
        title: t('Account and security'),
        intro: t('Use My profile to manage your name, email, and password.'),
        points: [
            t('Changing your password signs out sessions on other devices.'),
            t('Temporary passwords must be changed after the first login.'),
            t('Never share your password through an insecure channel.'),
        ],
        link: { href: '/profile', label: t('Open profile') },
        show: true,
    },
    {
        id: 'developer-only',
        icon: 'pi-lock',
        title: t('Developer-only areas'),
        intro: t('The following features are intentionally unavailable to non-Developer roles.'),
        points: [
            t('Developer Dashboard and system diagnostics.'),
            t('Import Blog.'),
            t('Homepage Hero schedule and hero image management.'),
        ],
        show: true,
        warning: true,
    },
    {
        id: 'troubleshooting',
        icon: 'pi-question-circle',
        title: t('If something does not work'),
        intro: t('Use these checks before contacting a Developer.'),
        points: [
            t('Make sure the latest changes were saved and the unsaved indicator is gone.'),
            t('Check the activity log when available.'),
            t('If a published article does not appear, the public site may still need rebuilding.'),
            t('Include the page URL, article title, and exact error message when reporting a problem.'),
        ],
        show: true,
    },
]);

const visibleSections = computed(() => {
    const needle = query.value.trim().toLowerCase();
    return sections.value.filter((section) => {
        if (!section.show) return false;
        if (!needle) return true;
        const haystack = [section.title, section.intro, ...section.points, section.link?.label ?? ''].join(' ').toLowerCase();
        return haystack.includes(needle);
    });
});
</script>

<template>
    <Head :title="t('User Manual')" />

    <PageHeader :title="t('User Manual')" :subtitle="t('A role-aware guide for using Yifang Blog.')">
        <Tag :value="roleName" severity="contrast" icon="pi pi-user" />
    </PageHeader>

    <section class="mb-6 overflow-hidden rounded-2xl bg-slate-950 p-6 text-white shadow-xl sm:p-8">
        <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-red-300">{{ t('Getting started') }}</p>
        <p class="mt-3 max-w-3xl text-lg leading-8 text-slate-200">
            {{ isDeveloper ? t('This manual includes role guidance and protected developer operations.') : t('This manual only shows instructions for features your role can access. Developer-only tools are hidden and protected.') }}
        </p>
        <div class="mt-5 max-w-xl">
            <IconField>
                <InputIcon class="pi pi-search" />
                <InputText v-model="query" :placeholder="t('Search the manual…')" fluid />
            </IconField>
        </div>
    </section>

    <div class="grid items-start gap-5 lg:grid-cols-2">
        <section v-for="section in visibleSections" :key="section.id" class="card card-pad">
            <div class="flex items-start gap-4">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-lg" :class="section.warning ? 'bg-amber-50 text-amber-600' : 'bg-red-50 text-brand'">
                    <i class="pi" :class="section.icon" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-semibold text-slate-900">{{ section.title }}</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-500">{{ section.intro }}</p>
                    <ul class="mt-4 space-y-2.5">
                        <li v-for="point in section.points" :key="point" class="flex items-start gap-2.5 text-[13px] leading-6 text-slate-600">
                            <i class="pi pi-check-circle mt-1 text-[11px] text-emerald-500" />
                            <span>{{ point }}</span>
                        </li>
                    </ul>
                    <Link v-if="section.link" :href="section.link.href" class="link mt-4 inline-flex text-sm">
                        {{ section.link.label }}
                        <i class="pi pi-arrow-right ml-1.5 text-[10px]" />
                    </Link>
                </div>
            </div>
        </section>
    </div>

    <div v-if="!visibleSections.length" class="card py-16 text-center">
        <i class="pi pi-search mb-3 text-3xl text-slate-300" />
        <p class="text-sm text-slate-500">{{ t('No manual sections match your search.') }}</p>
    </div>
</template>

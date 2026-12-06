<div
    x-data="{
        topMenuOpen: false,
        sidebarMenu: null,
        centerMenuOpen: false,
        notificationsOpen: false,
        eventMenu: null,
        settingsOpen: false,
        searchSidebar: '',
        tab: 'Timeline',
        matches(haystack) {
            const query = this.searchSidebar.trim().toLowerCase();
            return query === '' || String(haystack).includes(query);
        },
        caseUrl(base) {
            return base;
        },
        openEdit(data) {
            const url = new URL(@js(route('cases.index')), window.location.origin);
            url.searchParams.set('case', data.id);
            window.location = url.toString();
        }
    }"
    @click="if (!$event.target.closest('[data-copyable]')) { topMenuOpen = false; sidebarMenu = null; notificationsOpen = false }"
    class="flex h-screen w-full overflow-hidden bg-white text-gray-800"
>
    @include('casebook.partials.sidebar')
    <main class="flex-1 min-w-0 h-screen flex flex-col overflow-hidden">
        <header class="h-16 shrink-0 border-b border-gray-200 dark:border-[#262833] bg-white flex items-center justify-end px-6 sticky top-0 z-30">
            @include('casebook.partials.notifications')
        </header>
        <div class="flex-1 min-h-0 overflow-y-auto">

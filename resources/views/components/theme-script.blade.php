{{-- Before the page is painted: the theme and, with a menu, whether it is tucked away, so that nothing flashes. --}}
@props(['menu' => false])

<script>
    (() => {
        const root = document.documentElement;
        const read = (key) => {
            try {
                return localStorage.getItem(key);
            } catch {
                return null;
            }
        };

@if (config('admin-panel.theme.dark_mode', true))
        let theme = read('ap-theme');

        // Until the person chooses, the device's preference.
        if (theme !== 'light' && theme !== 'dark') {
            theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }

        root.dataset.apTheme = theme;
        root.style.colorScheme = theme;
@endif
@if ($menu)

        if (read('ap-sidebar') === 'closed') {
            root.dataset.apSidebar = 'closed';
        }
@endif
    })();
</script>

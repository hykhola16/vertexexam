<script>
    (() => {
        const getTheme = () => localStorage.getItem('theme') || 'light';

        const applyTheme = (theme) => {
            document.documentElement.setAttribute('data-theme', theme);
            document.body?.setAttribute('data-theme', theme);
        };

        const syncToggles = (theme) => {
            document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
                const label = button.querySelector('[data-theme-toggle-label]');
                const state = button.querySelector('[data-theme-toggle-state]');

                if (label) {
                    label.textContent = theme === 'light' ? 'Dark mode' : 'Light mode';
                }

                if (state) {
                    state.textContent = theme === 'light' ? 'Light' : 'Dark';
                }

                button.setAttribute('aria-label', theme === 'light' ? 'Switch to dark mode' : 'Switch to light mode');
            });
        };

        const bindToggles = () => {
            document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
                if (button.dataset.themeBound === '1') {
                    return;
                }

                button.dataset.themeBound = '1';
                button.addEventListener('click', () => {
                    const current = document.documentElement.getAttribute('data-theme') || 'light';
                    const next = current === 'light' ? 'dark' : 'light';
                    localStorage.setItem('theme', next);
                    applyTheme(next);
                    syncToggles(next);
                });
            });
        };

        const boot = () => {
            const theme = getTheme();
            applyTheme(theme);
            bindToggles();
            syncToggles(theme);
        };

        applyTheme(getTheme());
        document.addEventListener('DOMContentLoaded', boot);
        window.addEventListener('pageshow', boot);
    })();
</script>

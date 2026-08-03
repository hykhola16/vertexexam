import '../public-shell';
import '../../css/pages/welcome.css';

document.addEventListener('DOMContentLoaded', () => {
                const trigger = document.querySelector('[data-open-vertex-app]');

                if (!trigger) {
                    return;
                }

                let launchInFlight = false;

                trigger.addEventListener('click', (event) => {
                    const playStoreUrl = trigger.getAttribute('data-play-store-url') || trigger.href;
                    const appSchemeUrl = trigger.getAttribute('data-app-scheme-url') || 'vertexexam://open';
                    const androidIntentUrl = trigger.getAttribute('data-android-intent-url') || appSchemeUrl;
                    const userAgent = navigator.userAgent || '';
                    const isAndroid = /Android/i.test(userAgent);
                    const isMobile = /Android|iPhone|iPad|iPod/i.test(userAgent);

                    if (!isMobile) {
                        return;
                    }

                    event.preventDefault();

                    if (launchInFlight) {
                        return;
                    }

                    launchInFlight = true;

                    let appOpened = false;
                    let fallbackTimer = null;
                    let releaseTimer = null;

                    const cleanup = () => {
                        document.removeEventListener('visibilitychange', handleVisibilityChange);
                        window.removeEventListener('pagehide', markOpened);
                        window.removeEventListener('blur', markOpened);

                        if (fallbackTimer) {
                            window.clearTimeout(fallbackTimer);
                            fallbackTimer = null;
                        }
                    };

                    const releaseLock = () => {
                        if (releaseTimer) {
                            window.clearTimeout(releaseTimer);
                        }

                        releaseTimer = window.setTimeout(() => {
                            launchInFlight = false;
                        }, 200);
                    };

                    const markOpened = () => {
                        appOpened = true;
                        cleanup();
                        releaseLock();
                    };

                    const handleVisibilityChange = () => {
                        if (document.visibilityState === 'hidden') {
                            markOpened();
                        }
                    };

                    document.addEventListener('visibilitychange', handleVisibilityChange);
                    window.addEventListener('pagehide', markOpened, { once: true });
                    window.addEventListener('blur', markOpened, { once: true });

                    fallbackTimer = window.setTimeout(() => {
                        cleanup();
                        releaseLock();

                        if (!appOpened) {
                            window.location.href = playStoreUrl;
                        }
                    }, isAndroid ? 1400 : 1600);

                    window.location.href = isAndroid ? androidIntentUrl : appSchemeUrl;
                });
            });

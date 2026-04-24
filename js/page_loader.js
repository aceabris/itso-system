(function () {
    let loader;
    let hideTimer;

    function ensureLoader() {
        if (loader) return loader;

        loader = document.createElement('div');
        loader.className = 'page-loader';
        loader.setAttribute('aria-live', 'polite');
        loader.setAttribute('aria-label', 'Loading page');
        loader.innerHTML = '<div class="page-loader-spinner"></div>';
        document.body.appendChild(loader);

        return loader;
    }

    function showPageLoader() {
        clearTimeout(hideTimer);
        ensureLoader().classList.add('active');
    }

    function hidePageLoaderSoon() {
        hideTimer = setTimeout(function () {
            if (loader) loader.classList.remove('active');
        }, 150);
    }

    function isRedirectTarget(target) {
        const link = target.closest('a[href]');
        if (link) {
            const href = link.getAttribute('href') || '';
            return href && href !== '#' && !href.startsWith('javascript:') && link.target !== '_blank';
        }

        const button = target.closest('[data-page-loader], button[onclick*="location.href"], button[onclick*="window.location"]');
        return Boolean(button);
    }

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if (isRedirectTarget(event.target)) {
            showPageLoader();
        }
    }, true);

    window.addEventListener('pageshow', hidePageLoaderSoon);
    window.showPageLoader = showPageLoader;
})();

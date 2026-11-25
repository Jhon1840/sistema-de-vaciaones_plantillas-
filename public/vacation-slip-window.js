document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-vacation-slip-window]');

    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
    }

    const viewer = window.open('about:blank', '_blank', 'popup,width=1000,height=800');

    if (viewer) {
        event.preventDefault();
        viewer.opener = null;
        viewer.location.replace(link.href);
    }
});

{{-- Added by TrackPageView to counted public pages: once the page has fully loaded (images included) and has been visible
     $seconds seconds in all (time in another tab doesn't count), sends the view's token once. Nothing else is read or sent:
     no cookie, no screen size, no clicks --}}
<script data-view-token="{{ $token }}" data-view-url="{{ $url }}" data-view-seconds="{{ $seconds }}">
(() => {
    const script = document.currentScript;
    const token = script.dataset.viewToken, url = script.dataset.viewUrl;
    let remaining = Number(script.dataset.viewSeconds) * 1000, started = 0, timer = null, sent = false;

    const send = () => {
        sent = true;
        fetch(url, { method: 'POST', body: token, headers: { 'Content-Type': 'text/plain' }, credentials: 'same-origin', keepalive: true }).catch(() => {});
    };
    const resume = () => {
        if (!sent && !timer && document.visibilityState === 'visible') {
            started = Date.now();
            timer = setTimeout(send, remaining);
        }
    };
    const pause = () => {
        if (timer) {
            clearTimeout(timer);
            timer = null;
            remaining -= Date.now() - started;
        }
    };

    document.addEventListener('visibilitychange', () => (document.visibilityState === 'visible' ? resume() : pause()));
    document.readyState === 'complete' ? resume() : window.addEventListener('load', resume);
})();
</script>

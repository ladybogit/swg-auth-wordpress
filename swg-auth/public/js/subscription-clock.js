document.querySelectorAll('[data-swg-remaining]').forEach(clock => {
    const end = Date.now() + Number(clock.dataset.swgRemaining) * 1000;
    const tick = () => {
        const seconds = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        const days = Math.floor(seconds / 86400);
        const time = new Date(seconds * 1000).toISOString().slice(11, 19);
        clock.textContent = days + (days === 1 ? ' day ' : ' days ') + time;
        if (seconds > 0) setTimeout(tick, 1000);
    };
    tick();
});

document.addEventListener('DOMContentLoaded', () => {
    const burgerBtn = document.getElementById('burgerBtn');
    const navLinks = document.querySelector('.nav-links');

    if (!burgerBtn || !navLinks) {
        return;
    }

    const setOpen = (isOpen) => {
        navLinks.classList.toggle('is-open', isOpen);
        burgerBtn.classList.toggle('is-open', isOpen);
        burgerBtn.setAttribute('aria-expanded', String(isOpen));
    };

    burgerBtn.addEventListener('click', (event) => {
        event.stopPropagation();
        setOpen(!navLinks.classList.contains('is-open'));
    });

    navLinks.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            setOpen(false);
        }
    });

    document.addEventListener('click', (event) => {
        if (!navLinks.contains(event.target) && !burgerBtn.contains(event.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 960) {
            setOpen(false);
        }
    });
});
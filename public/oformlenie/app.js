document.addEventListener('DOMContentLoaded', () => {
    const optionCards = document.querySelectorAll('.option-card');

    optionCards.forEach((card) => {
        const radio = card.querySelector('input[type="radio"]');
        if (!radio) return;

        radio.addEventListener('change', () => {
            optionCards.forEach((item) => item.classList.remove('selected'));
            if (radio.checked) {
                card.classList.add('selected');
            }
        });
    });

    const burgerBtn = document.getElementById('burgerBtn');
    const navLinks = document.querySelector('.nav-links');

    if (burgerBtn && navLinks) {
        const closeMenu = () => {
            navLinks.classList.remove('is-open');
            burgerBtn.classList.remove('is-open');
            burgerBtn.setAttribute('aria-expanded', 'false');
        };

        burgerBtn.addEventListener('click', (event) => {
            event.stopPropagation();
            const isOpen = navLinks.classList.toggle('is-open');
            burgerBtn.classList.toggle('is-open', isOpen);
            burgerBtn.setAttribute('aria-expanded', String(isOpen));
        });

        navLinks.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', closeMenu);
        });

        document.addEventListener('click', (event) => {
            if (!navLinks.contains(event.target) && !burgerBtn.contains(event.target)) {
                closeMenu();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeMenu();
            }
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 960) {
                closeMenu();
            }
        });
    }
});
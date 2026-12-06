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
});
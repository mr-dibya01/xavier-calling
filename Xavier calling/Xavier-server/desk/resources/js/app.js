import './smooth.js';

const reveal = () => {
    if (!window.gsap) return;
    window.gsap.from('.reveal', { y: 22, opacity: 0, duration: 0.7, stagger: 0.08, ease: 'power3.out' });
};

const swipers = () => {
    if (!window.Swiper) return;
    document.querySelectorAll('[data-swiper]').forEach((el) => {
        new window.Swiper(el, {
            slidesPerView: 1.05,
            spaceBetween: 14,
            grabCursor: true,
            breakpoints: { 768: { slidesPerView: 2.1 }, 1100: { slidesPerView: 3 } },
        });
    });
};

reveal();
swipers();

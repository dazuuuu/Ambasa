(() => {
  const { gsap, ScrollTrigger } = window;
  if (!gsap || !ScrollTrigger) return;

  gsap.registerPlugin(ScrollTrigger);
  const media = gsap.matchMedia();
  media.add({
    motion: '(prefers-reduced-motion: no-preference)',
    desktop: '(min-width: 901px)'
  }, ({ conditions }) => {
    if (!conditions.motion) return;

    const distance = conditions.desktop ? 36 : 20;
    const ease = 'power3.out';
    const select = selector => gsap.utils.toArray(selector);

    // Each section enters once, with its own trigger so a long mobile grid
    // reveals naturally as the passenger scrolls down the page.
    function reveal(selector, from = {}, stagger = 0) {
      select(selector).forEach(element => {
        const index = Array.from(element.parentElement.children).indexOf(element);
        gsap.from(element, {
          opacity: 0,
          y: distance,
          duration: 0.85,
          ease,
          delay: Math.min(index, 3) * stagger,
          clearProps: 'opacity,transform,clipPath',
          ...from,
          scrollTrigger: { trigger: element, start: 'top 92%', once: true }
        });
      });
    }

    const heroText = select('.hero-copy > *, .hero-page .container > *, .website-article > a, .website-article > h1, .website-article > time');
    const heroPhoto = document.querySelector('.hero-bus-photo');
    if (window.scrollY < 60 && !location.hash) {
      const entrance = gsap.timeline({ defaults: { ease, duration: 0.85 } });
      if (heroText.length) {
        entrance.from(heroText, {
          opacity: 0, y: distance, stagger: 0.11, clearProps: 'opacity,transform'
        });
      }
      if (heroPhoto) {
        entrance.from(heroPhoto, {
          opacity: 0, scale: 0.97, clipPath: 'inset(0 100% 0 0 round 24px)',
          duration: 1.15, clearProps: 'opacity,transform,clipPath'
        }, 0.12);
      }
    }

    reveal('.section-head > *, .website-heading > *', { y: distance * 0.75 }, 0.075);
    reveal('.feature-card, .team-card, .website-card', { scale: 0.975 }, 0.09);
    reveal('.stats .stat', { y: distance * 0.6, scale: 0.94 }, 0.09);
    reveal('.cta-band', { scale: 0.98 });
    reveal('.about-photo, .map-frame, .website-article > img', {
      y: 12, clipPath: 'inset(0 0 100% 0 round 12px)', duration: 1.05
    });
    reveal('.about-copy > *', { x: conditions.desktop ? 24 : 0, y: 18 }, 0.07);
    reveal('.contact-card', { x: conditions.desktop ? -28 : 0, y: 16 }, 0.09);
    reveal('.contact-grid .form-card:not(:has(.form-status))', { x: conditions.desktop ? 28 : 0 });
    reveal('.website-article > p', { y: 22 });
    reveal('.footer-grid > div', { y: 18, duration: 0.7 }, 0.06);

    // Scrub the bus photography gently against native scrolling. Background
    // positioning keeps the images within their original layout and corners.
    if (conditions.desktop) {
      select('.hero-bus-photo, .about-photo, .map-frame').forEach(photo => {
        gsap.to(photo, {
          backgroundPositionY: '65%',
          ease: 'none',
          scrollTrigger: {
            trigger: photo,
            start: 'top bottom',
            end: 'bottom top',
            scrub: 0.8
          }
        });
      });
    }
  });
})();

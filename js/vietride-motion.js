(() => {
  const motion = matchMedia('(prefers-reduced-motion: no-preference)');
  const desktop = matchMedia('(hover: hover) and (pointer: fine)');
  const targets = document.querySelectorAll(
    '.vr-home-sections > section h2:not(.vr-bike h2, .vr-routes h2), #products .vr-bikes, .vr-page-intro h1, .vr-route-intro h1'
  );
  let observer, lenis;

  function update() {
    observer?.disconnect();
    lenis?.destroy();
    lenis = null;
    if (!motion.matches) return;
    if (desktop.matches && window.Lenis) {
      lenis = new window.Lenis({ lerp: .16, autoRaf: true, syncTouch: false, stopInertiaOnNavigate: true });
    }
    if (!('IntersectionObserver' in window)) return;
    observer = new IntersectionObserver(entries => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        observer.unobserve(entry.target);
        if (window.scrollY > 0) entry.target.classList.add('vr-revealed');
      }
    });
    for (const target of targets) observer.observe(target);
  }
  motion.addEventListener('change', update);
  desktop.addEventListener('change', update);
  update();
})();

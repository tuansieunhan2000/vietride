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
  document.querySelector('#vr-menu')?.addEventListener('click', event => {
    const link = event.target.closest('a');
    if (!lenis || !link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || (link.target && link.target !== '_self')) return;
    const url = new URL(link.href, location.href);
    if (url.origin !== location.origin || url.pathname !== location.pathname || url.search !== location.search || !url.hash) return;
    let target;
    try { target = document.getElementById(decodeURIComponent(url.hash.slice(1))); } catch { return; }
    if (!target) return;
    event.preventDefault();
    if (location.hash !== url.hash) history.pushState(null, '', url.hash);
    lenis.scrollTo(target, { duration: 1.1, lerp: 0 });
  });
  motion.addEventListener('change', update);
  desktop.addEventListener('change', update);
  update();
})();

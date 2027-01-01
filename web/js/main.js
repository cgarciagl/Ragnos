document.addEventListener("DOMContentLoaded", () => {
  /* --- Language Switcher --- */
  let savedLang = null;
  try {
    savedLang = window.localStorage.getItem("ragnos-language");
  } catch {
    // Storage may be unavailable in privacy-restricted contexts.
  }

  const LANGS = {
    es: { html: "es", title: document.title },
    en: { html: "en", title: "Ragnos — Modernize your systems with AI · Declarative PHP framework" },
    pt: { html: "pt-BR", title: "Ragnos — Modernize os seus sistemas com IA · Framework PHP declarativo" },
  };
  const browserLang = (navigator.language || "").slice(0, 2).toLowerCase();

  let currentLang = LANGS[savedLang] ? savedLang : LANGS[browserLang] ? browserLang : "en";

  const updateLang = () => {
    // Show only the current language, and pause any video that gets hidden
    document.querySelectorAll("[data-lang]").forEach((el) => {
      const isVisible = el.dataset.lang === currentLang;
      el.classList.toggle("hidden", !isVisible);
      if (!isVisible && el.tagName === "IFRAME") {
        el.contentWindow?.postMessage(
          '{"event":"command","func":"pauseVideo","args":""}',
          "*"
        );
      }
      if (!isVisible && el.tagName === "VIDEO") el.pause();
    });

    // Screenshots shared by Spanish and English have their own Portuguese version
    document.querySelectorAll("img[data-pt-src]").forEach((img) => {
      img.dataset.src ??= img.getAttribute("src");
      img.dataset.alt ??= img.alt;
      const pt = currentLang === "pt";
      const src = pt ? img.dataset.ptSrc : img.dataset.src;
      if (img.getAttribute("src") !== src) img.src = src;
      img.alt = pt ? img.dataset.ptAlt : img.dataset.alt;
    });

    document.documentElement.lang = LANGS[currentLang].html;
    document.title = LANGS[currentLang].title;
    document.querySelectorAll("[data-set-lang]").forEach((btn) => {
      btn.setAttribute("aria-pressed", String(btn.dataset.setLang === currentLang));
    });
  };

  // Initial call
  updateLang();

  document.querySelectorAll("[data-set-lang]").forEach((btn) => {
    btn.addEventListener("click", () => {
      currentLang = btn.dataset.setLang;
      try {
        window.localStorage.setItem("ragnos-language", currentLang);
      } catch {
        // Keep the preference for this session when storage is unavailable.
      }
      updateLang();
    });
  });

  /* --- Product tour tabs --- */
  document.querySelectorAll("[data-tour]").forEach((tour) => {
    const tabs = tour.querySelectorAll(".tour-tab");
    const shots = tour.querySelectorAll(".tour-shot");
    tabs.forEach((tab) => {
      tab.addEventListener("click", () => {
        const i = Number(tab.dataset.shot);
        tabs.forEach((t, k) => {
          t.classList.toggle("is-active", k === i);
          t.setAttribute("aria-selected", String(k === i));
        });
        shots.forEach((s, k) => s.classList.toggle("is-active", k === i));
      });
    });
  });

  /* --- Particles Background --- */
  const canvas = document.getElementById("particles-canvas");
  if (canvas) {
    const ctx = canvas.getContext("2d");
    let particlesArray;
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    const resizeCanvas = () => {
      canvas.width = window.innerWidth;
      canvas.height = window.innerHeight;
    };

    window.addEventListener("resize", () => {
      resizeCanvas();
      initParticles();
    });
    resizeCanvas();

    // Fire Spark Colors: Bright Orange, Gold, Red-Orange
    const getFireColor = () => {
      const colors = [
        "255, 165, 0", // Orange
        "255, 69, 0",  // Red-Orange
        "255, 215, 0", // Gold
        "234, 88, 12"  // Brand Orange
      ];
      return colors[Math.floor(Math.random() * colors.length)];
    };

    class Particle {
      constructor(x, y, dx, dy, size, alpha, color) {
        this.x = x;
        this.y = y;
        this.dx = dx; // Horizontal drift
        this.dy = dy; // Vertical rise
        this.size = size;
        this.alpha = alpha;
        this.color = color;
      }
      draw() {
        ctx.beginPath();
        ctx.arc(this.x, this.y, this.size, 0, Math.PI * 2, false);
        ctx.fillStyle = `rgba(${this.color}, ${this.alpha})`;
        // Add a glow effect
        ctx.shadowBlur = 10;
        ctx.shadowColor = `rgba(${this.color}, 0.8)`;
        ctx.fill();
        ctx.shadowBlur = 0; // Reset
      }
      update() {
        // Wrap around horizontally
        if (this.x > canvas.width) this.x = 0;
        if (this.x < 0) this.x = canvas.width;
        
        // Wrap around vertically (bottom to top if rising, or top to bottom)
        // Since we want sparks to rise, they go up (dy is negative).
        // If they go off top, reset to bottom.
        if (this.y < -10) this.y = canvas.height + 10;
        
        this.x += this.dx;
        this.y += this.dy;
        
        // Random slight flicker
        if(Math.random() > 0.95) {
           this.alpha = Math.random() * 0.5 + 0.5;
        }
        
        this.draw();
      }
    }

    function initParticles() {
      particlesArray = [];
      // Increase density slightly
      let numberOfParticles = (canvas.height * canvas.width) / (reduceMotion ? 36000 : 20000);
      for (let i = 0; i < numberOfParticles; i++) {
        let size = Math.random() * 3 + 1; // Slightly larger
        let x = Math.random() * canvas.width;
        let y = Math.random() * canvas.height;
        // Upward movement mostly
        let dx = (Math.random() - 0.5) * 1; 
        let dy = -Math.random() * 1.5 - 0.5; // Always negative (up), speed 0.5 to 2
        let alpha = Math.random() * 0.6 + 0.4; // Brighter
        let color = getFireColor();
        particlesArray.push(new Particle(x, y, dx, dy, size, alpha, color));
      }
    }

    // Connect particles logic removed to make them look more like individual sparks
    // But we can keep a subtle version if requested. User asked for "sparks", 
    // usually sparks don't connect. Let's remove connections for a cleaner "fire" look.
    
    function animateParticles() {
      requestAnimationFrame(animateParticles);
      ctx.clearRect(0, 0, canvas.width, canvas.height);
      particlesArray.forEach((p) => p.update());
    }

    initParticles();
    if (reduceMotion) {
      particlesArray.forEach((particle) => particle.draw());
    } else {
      animateParticles();
    }
  }
});

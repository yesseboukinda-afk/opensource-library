document.addEventListener('DOMContentLoaded', () => {
    // -----------------------------
    // ⬇️ ENHANCED SCROLL REVEAL ANIMATIONS
    // -----------------------------
    const revealElements = document.querySelectorAll('.livre, .glass-title, h2, .main-header');
    
    const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry, index) => {
            if (entry.isIntersecting) {
                // Staggered delay for cards
                const isCard = entry.target.classList.contains('livre');
                const delay = isCard ? (index % 5) * 100 : 0;
                
                setTimeout(() => {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0) scale(1) rotateX(0)';
                }, delay);
                revealObserver.unobserve(entry.target);
            }
        });
    }, { threshold: 0.05, rootMargin: '0px 0px 50px 0px' }); // Lower threshold and positive rootMargin for mobile reliability

    revealElements.forEach(el => {
        el.style.opacity = '0';
        // Add a slight 3D rotation and scale for a premium feel
        el.style.transform = 'translateY(40px) scale(0.96) rotateX(-8deg)';
        // Custom spring-like easing
        el.style.transition = 'opacity 0.6s ease-out, transform 0.6s cubic-bezier(0.23, 1, 0.32, 1)';
        revealObserver.observe(el);
    });

    // -----------------------------
    // 🖱️ PREMIUM TILT & GLARE EFFECT
    // -----------------------------
    const cards = document.querySelectorAll('.livre, .livre-card');
    cards.forEach(card => {
        // Prepare card for smooth transform transitions
        card.style.transition = 'transform 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94), border-color 0.3s, box-shadow 0.3s';
        
        card.addEventListener('mousemove', (e) => {
            const rect = card.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            
            // Calculate rotation (-12 to 12 degrees)
            const xPercent = (x / rect.width - 0.5) * 24;
            const yPercent = (y / rect.height - 0.5) * -24;
            
            card.style.transform = `perspective(1200px) rotateX(${yPercent}deg) rotateY(${xPercent}deg) scale(1.04) translateY(-6px)`;
            
            const glare = card.querySelector('.glare') || createGlare(card);
            glare.style.background = `radial-gradient(circle at ${x}px ${y}px, rgba(255,255,255,0.18) 0%, transparent 65%)`;
            glare.style.opacity = '1';
        });
        
        card.addEventListener('mouseleave', () => {
            card.style.transform = `perspective(1200px) rotateX(0deg) rotateY(0deg) scale(1) translateY(0)`;
            const glare = card.querySelector('.glare');
            if (glare) glare.style.opacity = '0';
        });
    });

    function createGlare(el) {
        const glare = document.createElement('div');
        glare.className = 'glare';
        glare.style.position = 'absolute';
        glare.style.top = '0';
        glare.style.left = '0';
        glare.style.width = '100%';
        glare.style.height = '100%';
        glare.style.pointerEvents = 'none';
        glare.style.borderRadius = 'inherit';
        glare.style.zIndex = '5';
        glare.style.opacity = '0';
        glare.style.transition = 'opacity 0.5s ease';
        el.appendChild(glare);
        return glare;
    }
});

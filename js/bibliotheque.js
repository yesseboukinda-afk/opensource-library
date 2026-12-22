document.addEventListener('DOMContentLoaded', () => {

    // ─── PDF lazy previews ──────────────────────────────────────────────────
    if (typeof pdfjsLib !== 'undefined') {
        pdfjsLib.GlobalWorkerOptions.workerSrc =
            'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';

        const previewObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (!entry.isIntersecting) return;
                const canvas = entry.target;
                if (canvas.dataset.loaded) return;
                canvas.dataset.loaded = 'true';
                previewObserver.unobserve(canvas);

                pdfjsLib.getDocument(canvas.dataset.pdf).promise
                    .then(pdf => pdf.getPage(1))
                    .then(page => {
                        const viewport = page.getViewport({ scale: 1.5 });
                        canvas.width  = viewport.width;
                        canvas.height = viewport.height;
                        page.render({ canvasContext: canvas.getContext('2d'), viewport });
                    })
                    .catch(() => {
                        // Remplacer par image par défaut si PDF inaccessible
                        const img = document.createElement('img');
                        img.src = 'images/default.jpg';
                        img.alt = 'Couverture';
                        canvas.replaceWith(img);
                    });
            });
        }, { rootMargin: '200px' });

        document.querySelectorAll('canvas.pdf-preview').forEach(c => previewObserver.observe(c));
    }

    // ─── Scroll-reveal animations ────────────────────────────────────────────
    const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry, index) => {
            if (!entry.isIntersecting) return;
            const delay = entry.target.classList.contains('livre') ? (index % 4) * 100 : 0;
            setTimeout(() => {
                entry.target.style.opacity = '1';
                entry.target.style.transform = 'translateY(0) scale(1) rotateX(0)';
            }, delay);
            revealObserver.unobserve(entry.target);
        });
    }, { threshold: 0.05, rootMargin: '0px 0px 50px 0px' });

    document.querySelectorAll('.livre, .categorie').forEach(el => {
        el.style.opacity    = '0';
        el.style.transform  = 'translateY(40px) scale(0.96) rotateX(-8deg)';
        el.style.transition = 'opacity 0.6s ease-out, transform 0.6s cubic-bezier(0.23, 1, 0.32, 1)';
        revealObserver.observe(el);
    });

    // ─── Premium tilt effect ────────────────────────────────────────────────
    document.querySelectorAll('.livre').forEach(card => {
        card.style.transition = 'transform 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94), border-color 0.3s, box-shadow 0.3s';
        
        card.addEventListener('mousemove', e => {
            const rect   = card.getBoundingClientRect();
            const xPct   = ((e.clientX - rect.left) / rect.width  - 0.5) * 24;
            const yPct   = ((e.clientY - rect.top)  / rect.height - 0.5) * -24;
            card.style.transform = `perspective(1200px) rotateX(${yPct}deg) rotateY(${xPct}deg) scale(1.04) translateY(-6px)`;

            const glare = card.querySelector('.glare') || createGlare(card);
            glare.style.background = `radial-gradient(circle at ${e.clientX - rect.left}px ${e.clientY - rect.top}px, rgba(255,255,255,0.18) 0%, transparent 65%)`;
            glare.style.opacity = '1';
        });

        card.addEventListener('mouseleave', () => {
            card.style.transform = `perspective(1200px) rotateX(0deg) rotateY(0deg) scale(1) translateY(0)`;
            const glare = card.querySelector('.glare');
            if (glare) glare.style.opacity = '0';
        });
    });

    function createGlare(el) {
        const g = document.createElement('div');
        g.className = 'glare';
        Object.assign(g.style, {
            position:'absolute', top:'0', left:'0', width:'100%', height:'100%',
            pointerEvents:'none', borderRadius:'inherit', zIndex:'1',
            opacity:'0', transition:'opacity 0.4s ease'
        });
        el.appendChild(g);
        return g;
    }

    // ─── Search autocomplete ────────────────────────────────────────────────
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        let debounceTimer;
        let suggestionBox;

        function getSuggestions(query) {
            if (query.length < 2) { hideSuggestions(); return; }
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(async () => {
                try {
                    const res  = await fetch(`search_suggest.php?q=${encodeURIComponent(query)}`);
                    const data = await res.json();
                    if (data.suggestions && data.suggestions.length > 0) {
                        showSuggestions(data.suggestions, query);
                    } else {
                        hideSuggestions();
                    }
                } catch { hideSuggestions(); }
            }, 220);
        }

        function showSuggestions(items, query) {
            hideSuggestions();
            suggestionBox = document.createElement('div');
            suggestionBox.id = 'search-suggestions';
            Object.assign(suggestionBox.style, {
                position:'absolute', top:'100%', left:'0', right:'0', zIndex:'999',
                background:'rgba(4,13,33,.97)', border:'1px solid rgba(255,255,255,.1)',
                borderRadius:'12px', marginTop:'4px', overflow:'hidden',
                boxShadow:'0 12px 40px rgba(0,0,0,.5)', backdropFilter:'blur(20px)'
            });

            items.slice(0, 8).forEach(item => {
                const div = document.createElement('div');
                div.innerHTML = `<i class="fas fa-${item.type === 'auteur' ? 'user' : 'book'}" 
                    style="color:var(--accent-cyan);margin-right:8px;width:14px;"></i>
                    <span>${highlightMatch(item.label, query)}</span>
                    <small style="color:var(--text-muted);margin-left:auto;">${item.type}</small>`;
                Object.assign(div.style, {
                    padding:'.65rem 1rem', cursor:'pointer', display:'flex',
                    alignItems:'center', gap:'6px', fontSize:'.9rem',
                    transition:'background .15s', borderBottom:'1px solid rgba(255,255,255,.05)'
                });
                div.addEventListener('mouseenter', () => div.style.background = 'rgba(59,130,246,.12)');
                div.addEventListener('mouseleave', () => div.style.background = '');
                div.addEventListener('click', () => {
                    searchInput.value = item.value;
                    hideSuggestions();
                    document.getElementById('searchForm')?.submit();
                });
                suggestionBox.appendChild(div);
            });

            const wrapper = searchInput.closest('.search-group') || searchInput.parentElement;
            wrapper.style.position = 'relative';
            wrapper.appendChild(suggestionBox);
        }

        function hideSuggestions() {
            if (suggestionBox) { suggestionBox.remove(); suggestionBox = null; }
        }

        function highlightMatch(text, query) {
            const re = new RegExp(`(${query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
            return text.replace(re, '<mark style="background:rgba(59,130,246,.3);color:white;border-radius:2px;">$1</mark>');
        }

        searchInput.addEventListener('input', e => getSuggestions(e.target.value.trim()));
        searchInput.addEventListener('blur',  () => setTimeout(hideSuggestions, 200));
        searchInput.addEventListener('keydown', e => {
            if (e.key === 'Escape') hideSuggestions();
        });
    }

    // ─── Back-to-top button ─────────────────────────────────────────────────
    const backBtn = document.getElementById('backToTop');
    if (backBtn) {
        window.addEventListener('scroll', () => {
            backBtn.classList.toggle('visible', window.scrollY > 400);
        }, { passive: true });

        backBtn.addEventListener('mousemove', e => {
            const rect = backBtn.getBoundingClientRect();
            const x = (e.clientX - rect.left - rect.width / 2) * 0.3;
            const y = (e.clientY - rect.top - rect.height / 2) * 0.3;
            backBtn.style.transform = `translate(${x}px, ${y}px)`;
        });

        backBtn.addEventListener('mouseleave', () => { backBtn.style.transform = ''; });
        backBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    }

    // ─── Active filter highlight ────────────────────────────────────────────
    document.querySelectorAll('.filters-row select').forEach(sel => {
        if (sel.value && sel.value !== 'all' && sel.value !== 'date') {
            sel.style.borderColor = 'var(--accent-cyan)';
            sel.style.boxShadow   = '0 0 0 2px rgba(6,182,212,.2)';
        }
        sel.addEventListener('change', () => {
            const active = sel.value && sel.value !== 'all' && sel.value !== 'date';
            sel.style.borderColor = active ? 'var(--accent-cyan)' : '';
            sel.style.boxShadow   = active ? '0 0 0 2px rgba(6,182,212,.2)' : '';
        });
    });
});

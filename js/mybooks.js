document.addEventListener('DOMContentLoaded', () => {
    // -----------------------------
    // ⬇️ SCROLL REVEAL ANIMATIONS
    // -----------------------------
    const revealElements = document.querySelectorAll('.card, h1, h2, form');
    
    const revealObserver = new IntersectionObserver((entries) => {
        entries.forEach((entry, index) => {
            if (entry.isIntersecting) {
                const delay = (index % 3) * 100;
                setTimeout(() => {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }, delay);
                revealObserver.unobserve(entry.target);
            }
        });
    }, { threshold: 0.1 });

    revealElements.forEach(el => {
        el.style.opacity = '0';
        el.style.transform = 'translateY(40px)';
        el.style.transition = 'all 1s cubic-bezier(0.22, 1, 0.36, 1)';
        revealObserver.observe(el);
    });

    // -----------------------------
    // 🖱️ PREMIUM TILT EFFECT
    // -----------------------------
    const cards = document.querySelectorAll('.card');
    cards.forEach(card => {
        card.addEventListener('mousemove', (e) => {
            const rect = card.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            
            const xPercent = (x / rect.width - 0.5) * 10; // Max 5deg for large cards
            const yPercent = (y / rect.height - 0.5) * -10;
            
            card.style.transform = `perspective(1000px) rotateX(${yPercent}deg) rotateY(${xPercent}deg)`;
            
            const glare = card.querySelector('.glare') || createGlare(card);
            glare.style.background = `radial-gradient(circle at ${x}px ${y}px, rgba(255,255,255,0.05) 0%, transparent 80%)`;
        });
        
        card.addEventListener('mouseleave', () => {
            card.style.transform = `perspective(1000px) rotateX(0deg) rotateY(0deg)`;
            const glare = card.querySelector('.glare');
            if (glare) glare.style.opacity = '0';
        });

        card.addEventListener('mouseenter', () => {
            const glare = card.querySelector('.glare') || createGlare(card);
            glare.style.opacity = '1';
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
        glare.style.zIndex = '1';
        glare.style.opacity = '0';
        glare.style.transition = 'opacity 0.4s ease';
        el.appendChild(glare);
        return glare;
    }

    // -----------------------------
    // 📤 AJAX UPLOAD (Enhanced)
    // -----------------------------
    const uploadForm = document.getElementById('ajaxUploadForm');
    if (uploadForm) {
        uploadForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const form = e.target;
            const fileInput = form.querySelector('input[name="book_file"]');
            const file = fileInput.files[0];

            if (!file) return alert("Veuillez sélectionner un fichier PDF.");
            if (file.size > 25 * 1024 * 1024) return alert("Le fichier dépasse 25 Mo.");

            const formData = new FormData(form);
            const progressContainer = document.getElementById('progressContainer');
            const progressBar = document.getElementById('progressBar');
            const progressText = document.getElementById('progressText');

            if (progressContainer) {
                progressContainer.style.display = 'block';
                progressContainer.style.opacity = '1';
            }

            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'mybooks_upload.php', true);

            xhr.upload.addEventListener('progress', (e) => {
                if (e.lengthComputable) {
                    const percent = Math.round((e.loaded / e.total) * 100);
                    if (progressBar) progressBar.style.width = percent + '%';
                    if (progressText) progressText.textContent = percent + '%';
                }
            });

            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        if (response.success) showSuccessAnimation(response.message);
                        else alert("❌ " + response.message);
                    } catch {
                        alert("Erreur inattendue.");
                    }
                }
            };
            xhr.send(formData);
        });
    }

    function showSuccessAnimation(message) {
        const overlay = document.createElement('div');
        overlay.id = 'successOverlay';
        overlay.style.position = 'fixed';
        overlay.style.top = '0';
        overlay.style.left = '0';
        overlay.style.width = '100%';
        overlay.style.height = '100%';
        overlay.style.background = 'rgba(4, 13, 33, 0.9)';
        overlay.style.backdropFilter = 'blur(10px)';
        overlay.style.zIndex = '10000';
        overlay.style.display = 'flex';
        overlay.style.justifyContent = 'center';
        overlay.style.alignItems = 'center';
        overlay.style.opacity = '0';
        overlay.style.transition = 'opacity 0.5s ease';

        overlay.innerHTML = `
            <div class="success-content" style="text-align: center; transform: scale(0.9); transition: transform 0.5s cubic-bezier(0.4, 0, 0.2, 1);">
                <div class="success-icon" style="font-size: 80px; color: #10b981; margin-bottom: 20px;">✓</div>
                <p style="font-size: 1.5rem; font-weight: 600;">${message}</p>
            </div>
        `;
        document.body.appendChild(overlay);
        
        setTimeout(() => {
            overlay.style.opacity = '1';
            overlay.querySelector('.success-content').style.transform = 'scale(1)';
            setTimeout(() => window.location.reload(), 2000);
        }, 10);
    }
});

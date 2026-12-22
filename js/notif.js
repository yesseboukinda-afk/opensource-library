(function() {
    if (/Mobi|Android/i.test(navigator.userAgent) && !localStorage.getItem('notifMobileShown')) {
        const overlay = document.createElement('div');
        Object.assign(overlay.style, {
            position: 'fixed',
            top: '0',
            left: '0',
            width: '100%',
            height: '100%',
            backgroundColor: 'rgba(4, 13, 33, 0.9)',
            backdropFilter: 'blur(20px)',
            webkitBackdropFilter: 'blur(20px)',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            zIndex: '10000',
            opacity: '0',
            transition: 'opacity 0.5s ease'
        });

        const card = document.createElement('div');
        Object.assign(card.style, {
            background: 'rgba(255, 255, 255, 0.03)',
            backdropFilter: 'blur(40px)',
            webkitBackdropFilter: 'blur(40px)',
            border: '1px solid rgba(255, 255, 255, 0.08)',
            borderRadius: '32px',
            padding: '40px 30px',
            width: '90%',
            maxWidth: '420px',
            textAlign: 'center',
            boxShadow: '0 40px 100px rgba(0,0,0,0.6)',
            fontFamily: "'Outfit', sans-serif",
            color: '#f8fafc',
            transform: 'scale(0.9) translateY(20px)',
            transition: 'all 0.6s cubic-bezier(0.22, 1, 0.36, 1)'
        });

        card.innerHTML = `
            <div style="font-size: 50px; color: #06b6d4; margin-bottom: 20px;"><i class="fas fa-mobile-alt"></i></div>
            <h2 style="margin-bottom:15px; font-size: 1.8rem; font-weight:700; background: linear-gradient(135deg, #fff, #06b6d4); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Expérience Mobile</h2>
            <p style="font-size:1rem; line-height:1.6; color: #94a3b8; margin-bottom:30px;">
                L'affichage sur mobile est actuellement limité. Pour une consultation optimale de vos documents PDF, nous vous recommandons d'utiliser une <strong>tablette</strong> ou un <strong>ordinateur</strong>.
            </p>
            <button id="closeNotif" style="
                width: 100%;
                padding:16px 30px;
                background: linear-gradient(135deg, #3b82f6, #06b6d4);
                color:#fff;
                border:none;
                border-radius:16px;
                cursor:pointer;
                font-weight:700;
                font-size:1rem;
                transition: all 0.3s ease;
                box-shadow: 0 10px 20px rgba(59, 130, 246, 0.2);">
                Continuer quand même
            </button>
        `;

        // Link FontAwesome if not present
        if (!document.querySelector('link[href*="font-awesome"]')) {
            const fa = document.createElement('link');
            fa.rel = 'stylesheet';
            fa.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css';
            document.head.appendChild(fa);
        }

        overlay.appendChild(card);
        document.body.appendChild(overlay);

        setTimeout(() => {
            overlay.style.opacity = '1';
            card.style.transform = 'scale(1) translateY(0)';
        }, 10);

        localStorage.setItem('notifMobileShown', 'true');

        document.getElementById('closeNotif').addEventListener('click', () => {
            overlay.style.opacity = '0';
            card.style.transform = 'scale(0.9) translateY(20px)';
            setTimeout(() => overlay.remove(), 500);
        });
    }
})();

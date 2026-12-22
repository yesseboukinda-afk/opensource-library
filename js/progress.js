document.addEventListener('DOMContentLoaded', () => {
    // Inject progress overlay HTML
    const overlay = document.createElement('div');
    overlay.className = 'progress-overlay';
    overlay.innerHTML = `
        <div class="progress-circle" style="--p: 0%;">
            <div class="progress-value">0%</div>
        </div>
        <div class="progress-text">Traitement en cours...</div>
    `;
    document.body.appendChild(overlay);

    const circle = overlay.querySelector('.progress-circle');
    const value = overlay.querySelector('.progress-value');
    const text = overlay.querySelector('.progress-text');

    const showProgress = (msg) => {
        text.textContent = msg;
        circle.style.setProperty('--p', '0%');
        value.textContent = '0%';
        overlay.classList.add('active');
    };

    const updateProgress = (percent) => {
        circle.style.setProperty('--p', `${percent}%`);
        value.textContent = `${Math.round(percent)}%`;
    };

    const hideProgress = () => {
        overlay.classList.remove('active');
    };

    // --- INTERCEPT DOWNLOADS ---
    document.body.addEventListener('click', e => {
        const btn = e.target.closest('a[href*="telechargement.php"]');
        if (btn && !btn.hasAttribute('download')) {
            e.preventDefault();
            const url = btn.href;
            const fileName = btn.closest('.livre-info, .overlay-content, .livre, tr')?.querySelector('h2, h3, td[data-label="Titre"]')?.textContent?.trim() || 'document';
            
            showProgress('Téléchargement...');
            
            const xhr = new XMLHttpRequest();
            xhr.open('GET', url, true);
            xhr.responseType = 'blob';
            
            xhr.onprogress = (event) => {
                if (event.lengthComputable) {
                    const percentComplete = (event.loaded / event.total) * 100;
                    updateProgress(percentComplete);
                } else {
                    let p = parseFloat(circle.style.getPropertyValue('--p')) || 0;
                    p = (p + 2) % 100;
                    updateProgress(p);
                }
            };
            
            xhr.onload = () => {
                if (xhr.status === 200) {
                    updateProgress(100);
                    setTimeout(hideProgress, 500);
                    
                    const blob = xhr.response;
                    const blobUrl = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = blobUrl;
                    a.download = fileName + '.pdf';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    URL.revokeObjectURL(blobUrl);
                } else {
                    hideProgress();
                    alert("Erreur lors du téléchargement. Le lien a peut-être expiré.");
                }
            };
            
            xhr.onerror = () => {
                hideProgress();
                alert("Erreur réseau.");
            };
            
            xhr.send();
        }
    });

    // --- INTERCEPT UPLOADS (mybooks.php) ---
    const uploadForm = document.getElementById('uploadForm');
    if (uploadForm) {
        uploadForm.addEventListener('submit', (e) => {
            const fileInput = uploadForm.querySelector('input[name="book_file"]');
            if (fileInput && fileInput.files[0] && fileInput.files[0].size > 25 * 1024 * 1024) {
                alert("Le fichier dépasse la taille maximale autorisée (25 Mo).");
                e.preventDefault();
                return;
            }
            
            e.preventDefault();
            showProgress('Envoi en cours...');
            
            const formData = new FormData(uploadForm);
            formData.append('submit_livre', '1');
            
            const xhr = new XMLHttpRequest();
            xhr.open('POST', uploadForm.action || window.location.href, true);
            
            xhr.upload.onprogress = (event) => {
                if (event.lengthComputable) {
                    const percentComplete = (event.loaded / event.total) * 100;
                    updateProgress(percentComplete);
                }
            };
            
            xhr.onload = () => {
                updateProgress(100);
                setTimeout(() => {
                    hideProgress();
                    // On success, simply reload the page to show the new book and any success messages
                    window.location.reload();
                }, 500);
            };
            
            xhr.onerror = () => {
                hideProgress();
                alert("Erreur réseau lors de l'envoi.");
            };
            
            xhr.send(formData);
        });
    }
});

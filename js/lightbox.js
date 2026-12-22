document.addEventListener('DOMContentLoaded', () => {
  const pdfLibInit = window.pdfjsLib || window['pdfjs-dist/build/pdf'];
  if (pdfLibInit) {
    pdfLibInit.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';
  }

  // Créer le lightbox s'il n'existe pas
  let lightbox = document.getElementById('lightbox');
  if (!lightbox) {
    lightbox = document.createElement('div');
    lightbox.id = 'lightbox';
    lightbox.className = 'lightbox-overlay';
    lightbox.innerHTML = `
      <div class="lightbox-toolbar" style="width: 100%; position: absolute; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; height: 60px;">
          <span class="lightbox-title" style="flex: 1; color: white; padding-left: 20px; font-weight: 600;">Lecture en cours</span>
          <span id="lightbox-page-indicator" style="color: rgba(255,255,255,0.8); font-size: 0.9rem; margin-right: 20px; font-weight: 500;"></span>
          <button id="lightbox-close" class="lb-btn close-btn" style="margin-right: 20px; z-index: 20;"><i class="fas fa-times"></i> Fermer</button>
          <div id="lightbox-progress-bar" style="position: absolute; bottom: 0; left: 0; height: 3px; background: #3b82f6; width: 0%; transition: width 0.3s ease; box-shadow: 0 0 8px #3b82f6;"></div>
      </div>
      <div class="lightbox-viewport" style="width: 100%; height: 100vh; display: flex; align-items: center; justify-content: center; overflow: hidden; padding-top: 60px;">
          <div id="flipbook-container" style="display: flex; justify-content: center; align-items: center; width: 100%; height: 100%;">
              <div id="flipbook"></div>
          </div>
      </div>
    `;
    document.body.appendChild(lightbox);
  }

  const closeBtn = lightbox.querySelector('#lightbox-close');
  const flipbookContainerOuter = lightbox.querySelector('#flipbook-container');
  let pageFlip = null;
  let saveTimeout = null;

  // Function to save reading progress (debounced)
  const saveProgress = (livreId, pageNum, totalPages) => {
    clearTimeout(saveTimeout);
    saveTimeout = setTimeout(() => {
      const fd = new FormData();
      fd.append('livre_id', livreId);
      fd.append('page', pageNum);
      fd.append('nb_pages', totalPages);
      fetch('save_progress.php', { method: 'POST', body: fd })
        .catch(err => console.error("Error saving progress", err));
    }, 1000); // 1s debounce
  };

  const openPDF = (url, id) => {
    // Recreate inner container to reset StPageFlip
    flipbookContainerOuter.innerHTML = '<div id="flipbook"></div>';
    const pdfContainer = lightbox.querySelector('#flipbook');
    const indicator = document.getElementById('lightbox-page-indicator');
    const progressBar = document.getElementById('lightbox-progress-bar');
    
    if (indicator) indicator.textContent = '';
    if (progressBar) progressBar.style.width = '0%';
    
    pdfContainer.innerHTML = '<div class="lightbox-loading"><div class="spinner"></div><p>Chargement du livre...</p></div>';
    lightbox.classList.add('active');
    document.body.style.overflow = 'hidden';

    // Check for libraries
    const pdfLib = window.pdfjsLib || window['pdfjs-dist/build/pdf'];
    const pfLib = window.St || window.StPageFlip || window.st;

    if (!pdfLib || !pfLib) {
      pdfContainer.innerHTML = '<div style="color:white; text-align:center;">Erreur: Les librairies de lecture sont bloquées par votre navigateur (CSP).<br>Veuillez désactiver vos bloqueurs de scripts.</div>';
      return;
    }

    const docPromise = pdfLib.getDocument(url).promise;
    docPromise.then(async (pdf) => {
      pdfContainer.innerHTML = '';
      const maxPages = Math.min(pdf.numPages, 100); // Limite à 100 pages pour les perfs

      // Retrieve progress if user is reading a saved book
      let startPage = 1;
      if (id) {
        try {
          const progressRes = await fetch(`get_progress.php?livre_id=${id}`);
          const progressData = await progressRes.json();
          if (progressData.success && progressData.page_courante) {
            startPage = Math.min(progressData.page_courante, maxPages);
          }
        } catch (e) {
          console.error("Erreur de récupération de la progression", e);
        }
      }

      // Load first page to get dimensions
      const firstPage = await pdf.getPage(1);
      const viewport = firstPage.getViewport({ scale: 1 });
      const pw = viewport.width;
      const ph = viewport.height;
      
      // Responsive sizing
      const screenW = window.innerWidth;
      const screenH = window.innerHeight - 80;
      
      // Use the detected library to create the book
      const PageFlipClass = pfLib.PageFlip || pfLib;
      pageFlip = new PageFlipClass(pdfContainer, {
        width: pw,
        height: ph,
        size: "stretch",
        minWidth: pw * 0.3,
        maxWidth: pw * 1.5,
        minHeight: ph * 0.3,
        maxHeight: ph * 1.5,
        drawShadow: true,
        showCover: true,
        usePortrait: window.innerWidth < 800,
        maxShadowOpacity: 0.5,
        mobileScrollSupport: true
      });

      // Prepare pages in DOM (required by StPageFlip before loadFromHTML)
      const pages = [];
      for (let i = 1; i <= maxPages; i++) {
        const pageDiv = document.createElement('div');
        pageDiv.className = 'page';
        pageDiv.style.backgroundColor = '#fff';
        pageDiv.style.border = '1px solid #ddd';
        
        const canvas = document.createElement('canvas');
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.display = 'block';
        
        pageDiv.appendChild(canvas);
        pdfContainer.appendChild(pageDiv);
        pages.push({ pageNum: i, canvas: canvas });
      }

      pageFlip.loadFromHTML(document.querySelectorAll('.page'));

      // Function to render a specific page
      const renderPage = async (pageNum, canvas) => {
        if (canvas.dataset.rendered) return;
        canvas.dataset.rendered = "true"; // mark to avoid concurrent renders
        try {
            const page = await pdf.getPage(pageNum);
            const vp = page.getViewport({ scale: 1.5 }); // High res rendering
            canvas.width = vp.width;
            canvas.height = vp.height;
            await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
        } catch(e) {
            console.error("Render error page", pageNum, e);
        }
      };

      // Initial render around the starting page (resuming reading progress)
      const startIdx = startPage - 1;
      const pagesToRender = new Set();
      // Render Cover & Page 1
      pagesToRender.add(0);
      pagesToRender.add(1);
      // Render surrounding pages
      for (let i = Math.max(0, startIdx - 2); i < Math.min(pages.length, startIdx + 4); i++) {
        pagesToRender.add(i);
      }
      pagesToRender.forEach(i => {
        if (pages[i]) renderPage(pages[i].pageNum, pages[i].canvas);
      });

      // Turn to saved page if applicable
      if (startPage > 1) {
        setTimeout(() => {
          if (pageFlip) {
            try {
              if (typeof pageFlip.turnToPage === 'function') {
                pageFlip.turnToPage(startIdx);
              } else if (typeof pageFlip.flip === 'function') {
                pageFlip.flip(startIdx);
              }
            } catch (err) {
              console.error("Error turning to saved page", err);
            }
          }
        }, 150);
      }

      // Initial update for indicator and progress bar
      if (indicator) indicator.textContent = `Page ${startPage} sur ${pdf.numPages}`;
      if (progressBar) progressBar.style.width = `${Math.round((startPage / pdf.numPages) * 100)}%`;

      // Render more pages dynamically when flipping & save reading progress
      pageFlip.on('flip', (e) => {
        const p = e.data; // Current page index (0-indexed)
        const currentPage = p + 1;
        const total = pdf.numPages;

        // Render current and next few pages ahead
        for (let i = Math.max(0, p - 2); i < Math.min(pages.length, p + 4); i++) {
          renderPage(pages[i].pageNum, pages[i].canvas);
        }

        // Update progress bar and page indicator
        if (indicator) indicator.textContent = `Page ${currentPage} sur ${total}`;
        if (progressBar) progressBar.style.width = `${Math.round((currentPage / total) * 100)}%`;

        // Save progress to database
        if (id) {
          saveProgress(id, currentPage, total);
        }
      });

    }).catch(e => {
      console.error(e);
      pdfContainer.innerHTML = `<div style="color:white; text-align:center; padding: 20px;">
        <i class="fas fa-exclamation-circle" style="font-size: 2rem; color: #ff4444; margin-bottom: 10px;"></i><br>
        Impossible de charger le PDF.<br>
        <small style="opacity: 0.7;">Le fichier est peut-être absent, corrompu ou protégé.</small><br>
        <code style="display:block; margin-top:10px; background:rgba(255,255,255,0.1); padding:5px; font-size:0.8rem; word-break:break-all;">URL: ${url}</code>
      </div>`;
    });
  };

  // Intercept all links opening a PDF
  document.body.addEventListener('click', e => {
    const link = e.target.closest('.open-pdf');
    if (link) {
      e.preventDefault();
      const url = link.getAttribute('data-pdf');
      const id = link.getAttribute('data-id');
      if (url) openPDF(url, id);
    }
  });

  const closeLightbox = () => {
    lightbox.classList.remove('active');
    setTimeout(() => {
      if (pageFlip) {
        pageFlip.destroy();
        pageFlip = null;
      }
      flipbookContainerOuter.innerHTML = '';
      document.body.style.overflow = '';
    }, 300);
  };

  if (closeBtn) closeBtn.addEventListener('click', closeLightbox);
  
  // Fermer en cliquant à l'extérieur
  lightbox.addEventListener('click', e => {
    if (e.target.classList.contains('lightbox-viewport') || e.target.id === 'flipbook-container') {
        closeLightbox();
    }
  });
  
  window.addEventListener('keydown', e => e.key === 'Escape' && closeLightbox());
});

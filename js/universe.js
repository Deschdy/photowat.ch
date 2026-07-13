// Universe.js - Dynamische 3D Bilderwolke für Jodlerfest
// Energisch, chaotisch, überall etwas los!

class ImageUniverse {
  constructor(containerId) {
    this.container = document.getElementById(containerId);
    this.images = [...images]; // Aus data.js

    // Punkte der Wolke sind Tag-basiert (nicht kategorie-basiert)
    this.cloudTags = this.collectTagsFromGlobalsOrImages();
    this.displayedItems = this.cloudTags.map((tag, i) => ({
      type: 'tag',
      label: this.formatTagLabel(tag),
      tag,
      id: i
    }));
    this.selectedTags = new Set();
    this.angle = 0;
    this.floatingPoints = [];
    this.activeImage = null;
    this.imagePositions = []; // Store positions for click detection
    this.initTime = null; // Track initialization time for smooth startup ramp
    this.currentModalImage = null;
    this.currentPhotoIndex = null;
    this.downloadAuthorized = false;
    this.downloadAuthStatusEndpoint = 'download-auth.php?action=status';
    this.downloadEndpoint = 'download.php';
    this.downloadConsentMailEndpoint = 'download-consent-mail.php';
    this.downloadVerifyCodeEndpoint = 'download-verify-code.php';
    this.pendingDownloadEmail = '';
    
    // Settings für Energie & Dynamik (Werte in Radians pro Millisekunde)
    this.settings = {
      speed: 0.0003,        // Noch ruhigere Winkelgeschwindigkeit (rad/ms)
      scale: 0.95,          // Etwas größer skaliert
      distance: 320,        // Leichte Verkleinerung der Wolke
      chaos: 0.00005,       // Sehr dezentes zufälliges Ruckeln
      particleSize: 0.6,    // Größere Partikel
      rotationX: 0.05,      // Sehr leichte Rotation auf X-Achse
      rotationY: 0.06,      // Sehr leichte Rotation auf Y-Achse
    };

    // Mobile Anpassungen
    this.updateSettingsForScreen();
    
    this.init();
  }

  collectTagsFromGlobalsOrImages() {
    const unique = {};

    if (typeof allTags !== 'undefined' && Array.isArray(allTags)) {
      allTags.forEach((tag) => {
        const clean = String(tag || '').trim().toLowerCase();
        if (clean) {
          unique[clean] = true;
        }
      });
    }

    if (Object.keys(unique).length === 0 && Array.isArray(this.images)) {
      this.images.forEach((img) => {
        if (!img || !Array.isArray(img.tags)) {
          return;
        }
        img.tags.forEach((tag) => {
          const clean = String(tag || '').trim().toLowerCase();
          if (clean) {
            unique[clean] = true;
          }
        });
      });
    }

    const tags = Object.keys(unique).sort((a, b) => a.localeCompare(b));
    return tags;
  }

  formatTagLabel(tag) {
    const value = String(tag || '').trim();
    return value ? value.charAt(0).toUpperCase() + value.slice(1) : '';
  }
  
  init() {
    this.createCanvas();
    this.setupEventListeners();
    this.updateDisplay();
    this.syncFloatingPoints();
    this.initTime = Date.now(); // Starte Initialization-Timer für sanfte Startup-Rampe
    this.refreshDownloadAuthStatus();
    this.animate();
  }
  
  createCanvas() {
    this.canvas = document.createElement('canvas');
    this.canvas.className = 'universe-canvas';
    this.ctx = this.canvas.getContext('2d');
    this.resizeCanvas();
    this.container.appendChild(this.canvas);
    
    // Canvas Event Listeners
    this.canvas.addEventListener('click', (e) => this.handleCanvasClick(e));
    this.lastTimestamp = null;
    // Make canvas focusable so we can return focus to it from modal
    this.canvas.tabIndex = 0;
  }
  
  updateSettingsForScreen() {
    const width = this.container.clientWidth;
    const height = this.container.clientHeight;
    const shortestSide = Math.max(1, Math.min(width, height));
    const isMobile = shortestSide <= 768;
    const isSmallPhone = shortestSide <= 480;
    const isLandscape = width > height; // Für Orientierungsprüfung

    if (isSmallPhone) {
      // Sehr kleine Geräte
      this.settings.scale = 0.66;
      this.settings.distance = Math.max(112, Math.round(shortestSide * 0.26));
      this.settings.particleSize = isLandscape ? 0.46 : 0.72; // Kleiner im Landscape
    } else if (isMobile) {
      // Tablets & mobile
      this.settings.scale = 0.76;
      this.settings.distance = Math.max(140, Math.round(shortestSide * 0.3));
      this.settings.particleSize = isLandscape ? 0.58 : 0.84; // Kleiner im Landscape
    } else {
      // Desktop
      this.settings.scale = 0.98;
      this.settings.distance = 420;
      this.settings.particleSize = 1;
    }
  }
  
  resizeCanvas() {
    this.updateSettingsForScreen();
    
    const dpr = window.devicePixelRatio || 1;
    const cssWidth = this.container.clientWidth;
    const cssHeight = this.container.clientHeight;

    // Set backing store size
    this.canvas.width = Math.max(1, Math.round(cssWidth * dpr));
    this.canvas.height = Math.max(1, Math.round(cssHeight * dpr));

    // Match CSS size
    this.canvas.style.width = cssWidth + 'px';
    this.canvas.style.height = cssHeight + 'px';

    // Scale drawing operations so coordinates are in CSS pixels
    this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    // Bei Resize die schwebenden Punkte auf neue Grenzen anpassen.
    this.syncFloatingPoints();
  }
  
  setupEventListeners() {
    window.addEventListener('resize', () => this.resizeCanvas());

    // Tag Filter (Event Delegation, damit dynamisch gerenderte Buttons funktionieren)
    const tagContainer = document.getElementById('tag-container');
    if (tagContainer) {
      tagContainer.addEventListener('click', (event) => {
        const btn = event.target.closest('.tag-button');
        if (!btn) {
          return;
        }
        this.toggleTag(String(btn.dataset.tag || '').toLowerCase());
      });
    }
    
    // Clear Filter Button
    const clearBtn = document.getElementById('clear-filters');
    if (clearBtn) {
      clearBtn.addEventListener('click', () => this.clearFilters());
    }
  }
  
  toggleTag(tag) {
    const cleanTag = String(tag || '').toLowerCase();
    if (!cleanTag) {
      return;
    }

    if (this.selectedTags.has(cleanTag)) {
      this.selectedTags.delete(cleanTag);
    } else {
      this.selectedTags.add(cleanTag);
    }
    this.updateTagButtons();
    this.updateDisplay();
  }
  
  clearFilters() {
    this.selectedTags.clear();
    this.updateTagButtons();
    this.updateDisplay();
  }
  
  updateDisplay() {
    // Wolkenpunkte entsprechen den Tags; optional auf aktive Tags eingrenzen
    const source = this.selectedTags.size > 0
      ? this.cloudTags.filter((tag) => this.selectedTags.has(tag))
      : this.cloudTags;

    this.displayedItems = source.map((tag, i) => ({
      type: 'tag',
      label: this.formatTagLabel(tag),
      tag,
      id: i
    }));

    this.syncFloatingPoints();
  }

  syncFloatingPoints() {
    const existing = new Map(
      this.floatingPoints.map((point) => [String(point.item?.tag || ''), point])
    );

    this.floatingPoints = this.displayedItems.map((item) => {
      const key = String(item.tag || '');
      const point = existing.get(key);
      if (point) {
        point.item = item;
        return point;
      }
      return this.createFloatingPoint(item);
    });
  }

  createFloatingPoint(item) {
    const bounds = this.getMotionBounds();
    const motion = this.getMotionProfile();
    const randomSpeed = (24 + Math.random() * 26) * motion.planarSpeedMultiplier;
    const angle = Math.random() * Math.PI * 2;

    return {
      item,
      x: (Math.random() * 2 - 1) * bounds.radiusX,
      y: (Math.random() * 2 - 1) * bounds.radiusY,
      z: (Math.random() * 2 - 1) * bounds.radiusZ,
      vx: Math.cos(angle) * randomSpeed,
      vy: Math.sin(angle) * randomSpeed,
      vz: (Math.random() * 2 - 1) * 10 * motion.depthSpeedMultiplier
    };
  }

  getMotionBounds() {
    const width = Math.max(1, this.container.clientWidth);
    const height = Math.max(1, this.container.clientHeight);
    const isMobile = width <= 768;

    return {
      radiusX: Math.max(140, (width * (isMobile ? 0.54 : 0.56)) / 2),
      radiusY: Math.max(120, (height * (isMobile ? 0.74 : 0.80)) / 2),
      radiusZ: Math.max(100, this.settings.distance * 0.6)
    };
  }

  getMotionProfile() {
    const width = Math.max(1, this.container.clientWidth);
    const height = Math.max(1, this.container.clientHeight);
    const shortestSide = Math.max(1, Math.min(width, height));

    if (shortestSide <= 480) {
      return {
        planarSpeedMultiplier: 0.95,
        depthSpeedMultiplier: 0.95,
        planarTurbulence: 5.5,
        depthTurbulence: 1.8,
        damping: 0.995
      };
    }

    if (shortestSide <= 768) {
      return {
        planarSpeedMultiplier: 1,
        depthSpeedMultiplier: 1,
        planarTurbulence: 6,
        depthTurbulence: 2,
        damping: 0.995
      };
    }

    if (width >= 1600 || shortestSide >= 1000) {
      return {
        planarSpeedMultiplier: 2.15,
        depthSpeedMultiplier: 1.8,
        planarTurbulence: 12.8,
        depthTurbulence: 3.9,
        damping: 0.9965
      };
    }

    if (width >= 1200) {
      return {
        planarSpeedMultiplier: 1.8,
        depthSpeedMultiplier: 1.55,
        planarTurbulence: 10.6,
        depthTurbulence: 3.2,
        damping: 0.9962
      };
    }

    return {
      planarSpeedMultiplier: 1.45,
      depthSpeedMultiplier: 1.28,
      planarTurbulence: 8.2,
      depthTurbulence: 2.6,
      damping: 0.9958
    };
  }

  updateFloatingPoints(dt) {
    const bounds = this.getMotionBounds();
    const motion = this.getMotionProfile();
    const width = this.container.clientWidth;
    const height = this.container.clientHeight;
    const shortestSide = Math.max(1, Math.min(width, height));
    const isMobileLandscape = width > height && Math.min(width, height) <= 768;
    const isDesktop = shortestSide > 768;

    // Zuerst: Aktualisiere Positionen
    this.floatingPoints.forEach((point) => {
      point.vx += (Math.random() * 2 - 1) * motion.planarTurbulence * dt;
      point.vy += (Math.random() * 2 - 1) * motion.planarTurbulence * dt;
      point.vz += (Math.random() * 2 - 1) * motion.depthTurbulence * dt;

      point.vx *= motion.damping;
      point.vy *= motion.damping;
      point.vz *= motion.damping;

      point.x += point.vx * dt;
      point.y += point.vy * dt;
      point.z += point.vz * dt;

      if (point.x < -bounds.radiusX || point.x > bounds.radiusX) {
        point.x = Math.max(-bounds.radiusX, Math.min(bounds.radiusX, point.x));
        point.vx *= -0.9;
      }
      if (point.y < -bounds.radiusY || point.y > bounds.radiusY) {
        point.y = Math.max(-bounds.radiusY, Math.min(bounds.radiusY, point.y));
        point.vy *= -0.9;
      }
      if (point.z < -bounds.radiusZ || point.z > bounds.radiusZ) {
        point.z = Math.max(-bounds.radiusZ, Math.min(bounds.radiusZ, point.z));
        point.vz *= -0.85;
      }

      // Schätze Text-Größe basierend auf Z-Position (Tiefe).
      const scale = (500 + point.z) / 500 * this.settings.scale;
      const size = 100 * scale;
      const pointSize = size * (this.settings.particleSize || 1);
      const minFont = isMobileLandscape ? 11 : (isDesktop ? 16 : 14);
      const fontScale = isDesktop ? 0.27 : 0.24;
      const maxFont = isDesktop ? 48 : 44;
      const fontSize = Math.max(minFont, Math.min(maxFont, pointSize * fontScale));
      const labelLen = String(point.item?.label || '').length;
      const textWidth = Math.max(36, labelLen * (fontSize * 0.5));
      point.w = textWidth + 18;
      point.h = Math.max(fontSize + 10, 26);
    });

    // Zweiten: Kollisionserkennung und Abstoßung
    for (let i = 0; i < this.floatingPoints.length; i++) {
      for (let j = i + 1; j < this.floatingPoints.length; j++) {
        const p1 = this.floatingPoints[i];
        const p2 = this.floatingPoints[j];

        const dx = p2.x - p1.x;
        const dy = p2.y - p1.y;
        const dist = Math.sqrt(dx * dx + dy * dy);

        // Minimale Distanz zwischen Box-Mittelpunkten
        const minDist = (p1.w + p2.w) / 2 + (p1.h + p2.h) / 4;

        if (dist < minDist && dist > 0.1) {
          // Sanfte Rampe für Startup: erst 0, dann langsam zu 1 nach ~2-3 Sekunden
          let rampFactor = 1.0;
          if (this.initTime !== null) {
            const elapsedMs = Date.now() - this.initTime;
            rampFactor = Math.min(1.0, elapsedMs / 2500); // 2.5 Sekunden bis volle Kraft
          }

          // Abstoßende Kraft mit Rampen-Faktor und Viewport-Anpassung
          const baseForce = 0.25; // Etwas schwächer als vorher für Mobilgeräte
          const force = (minDist - dist) * baseForce * rampFactor;
          const nx = dx / dist;
          const ny = dy / dist;

          p1.vx -= nx * force;
          p1.vy -= ny * force;
          p2.vx += nx * force;
          p2.vy += ny * force;
        }
      }
    }
  }
  
  animate(timestamp) {
    // Benutze timestamp um delta-time basierte Animation zu erreichen
    if (!timestamp) timestamp = Date.now();
    if (this.lastTimestamp == null) this.lastTimestamp = timestamp;
    const dt = timestamp - this.lastTimestamp; // ms
    this.lastTimestamp = timestamp;

    const dtSec = Math.max(0.001, Math.min(0.05, dt / 1000));

    this.updateFloatingPoints(dtSec);

    // Canvas löschen statt zu füllen — CSS-Hintergrundbild bleibt sichtbar
    this.ctx.clearRect(0, 0, this.container.clientWidth, this.container.clientHeight);

    // Zurücksetzen der Positionen für Click-Detection
    this.imagePositions = [];

    // Position center in CSS-Pixel-Koordinaten
    const centerX = this.container.clientWidth / 2;
    const centerY = this.container.clientHeight / 2;

    // Zeichne Kategorien mit freiem Schwebemuster.
    this.floatingPoints.forEach((point) => {
      const x = point.x;
      const y = point.y;
      const z = point.z;

      // Perspective
      const scale = (500 + z) / 500 * this.settings.scale;
      const projX = centerX + x * scale;
      let projY = centerY + y * scale;

      // Größe & Opazität basierend auf Tiefe (größere Punkte für bessere Klickbarkeit)
      const size = 100 * scale;
      const opacity = 0.3 + (scale - 0.4) * 0.7;

      // Halte Punkte im sichtbaren Bereich, damit oben/unten nichts abgeschnitten wird.
      const verticalMargin = Math.max(36, size * 0.6);
      projY = Math.max(verticalMargin, Math.min(this.container.clientHeight - verticalMargin, projY));

      const horizontalMargin = Math.max(40, size * 0.55);
      const safeX = Math.max(horizontalMargin, Math.min(this.container.clientWidth - horizontalMargin, projX));

      // Zeichne Kategorie-Label als Kreis mit Text
      this.drawCategoryCircle(point.item, safeX, projY, size, opacity);
    });

    requestAnimationFrame((t) => this.animate(t));
  }
  
  drawCategoryCircle(item, x, y, size, opacity) {
    const pointSize = size * (this.settings.particleSize || 1);
    const label = String(item.label || '').trim();
    if (!label) {
      return;
    }

    const width = this.container.clientWidth;
    const height = this.container.clientHeight;
    const shortestSide = Math.max(1, Math.min(width, height));
    const isMobileLandscape = width > height && shortestSide <= 768;
    const isDesktop = shortestSide > 768;
    const minFont = isMobileLandscape ? 11 : (isDesktop ? 16 : 14);
    const fontScale = isDesktop ? 0.27 : 0.24;
    const maxFont = isDesktop ? 48 : 44;
    const fontSize = Math.max(minFont, Math.min(maxFont, pointSize * fontScale));
    this.ctx.font = `700 ${fontSize}px Arial`;
    this.ctx.textAlign = 'center';
    this.ctx.textBaseline = 'middle';

    const metrics = this.ctx.measureText(label);
    const textWidth = Math.max(36, metrics.width);
    const hitWidth = textWidth + 18;
    const hitHeight = Math.max(fontSize + 10, 26);

    // Leichtes rotes Glow für Wörter ohne Rahmen.
    this.ctx.shadowColor = `rgba(196, 30, 58, ${Math.min(0.7, opacity + 0.05)})`;
    this.ctx.shadowBlur = Math.max(10, fontSize * 0.4);
    this.ctx.fillStyle = `rgba(255, 255, 255, ${Math.min(1, opacity + 0.25)})`;
    this.ctx.fillText(label, x, y);
    this.ctx.shadowBlur = 0;

    // Speichere Rechteck-Hitbox für Click-Detection.
    this.imagePositions.push({ item, x, y, w: hitWidth, h: hitHeight });
  }
  
  drawImageCircle(img, x, y, size, opacity) {
    const pointSize = size * (this.settings.particleSize || 1);

    // Schatten
    this.ctx.fillStyle = `rgba(0, 0, 0, ${opacity * 0.3})`;
    this.ctx.beginPath();
    this.ctx.arc(x, y, pointSize * 0.55, 0, Math.PI * 2);
    this.ctx.fill();
    
    // Kreis mit Gradient
    const gradient = this.ctx.createRadialGradient(x - pointSize * 0.2, y - pointSize * 0.2, 0, x, y, pointSize * 0.5);
    gradient.addColorStop(0, `rgba(196, 30, 58, ${opacity})`);
    gradient.addColorStop(1, `rgba(139, 21, 56, ${opacity * 0.5})`);
    
    this.ctx.fillStyle = gradient;
    this.ctx.beginPath();
    this.ctx.arc(x, y, pointSize * 0.5, 0, Math.PI * 2);
    this.ctx.fill();
    
    // Border für Glow-Effekt
    this.ctx.strokeStyle = `rgba(245, 245, 245, ${opacity * 0.8})`;
    this.ctx.lineWidth = 2;
    this.ctx.stroke();
    
      // Speichere Position für Click-Detection (Radius in CSS-Pixeln)
      this.imagePositions.push({ img, x, y, r: pointSize * 0.5 });
    
    // Text
    this.ctx.fillStyle = `rgba(255, 255, 255, ${opacity})`;
    this.ctx.font = `bold ${Math.max(10, pointSize * 0.15)}px Arial`;
    this.ctx.textAlign = 'center';
    this.ctx.textBaseline = 'middle';
    
    const text = img.title.substring(0, 20);
    this.ctx.fillText(text, x, y - pointSize * 0.15);
    
    // Tag als Info
    const primaryTag = img.tags[0];
    this.ctx.font = `${Math.max(8, pointSize * 0.1)}px Arial`;
    this.ctx.fillStyle = `rgba(245, 245, 245, ${opacity * 0.7})`;
    this.ctx.fillText(primaryTag, x, y + pointSize * 0.15);
  }
  
  
    handleCanvasClick(e) {
      const rect = this.canvas.getBoundingClientRect();
      const clickX = e.clientX - rect.left;
      const clickY = e.clientY - rect.top;
    
      // Überprüfe gegen gespeicherte Positionen
      for (let i = 0; i < this.imagePositions.length; i++) {
        const pos = this.imagePositions[i];
        const hasBox = typeof pos.w === 'number' && typeof pos.h === 'number';
        const hit = hasBox
          ? (clickX >= pos.x - pos.w / 2
            && clickX <= pos.x + pos.w / 2
            && clickY >= pos.y - pos.h / 2
            && clickY <= pos.y + pos.h / 2)
          : (Math.sqrt((clickX - pos.x) ** 2 + (clickY - pos.y) ** 2) < pos.r * 1.3);

        if (hit) {
          if (pos.item) {
            // Tag-Punkt wurde geklickt - filter nach diesem Tag
            this.selectedTags.clear();
            this.selectedTags.add(String(pos.item.tag || '').toLowerCase());
            this.filterAndShowPhotos(pos.item.tag);
          } else if (pos.img) {
            // Bild wurde geklickt (fallback)
            this.showImageDetail(pos.img);
          }
          return;
        }
      }
    }

    filterAndShowPhotos(tag) {
      // Filtere Fotos nach Tag und zeige die erste
      const selectedTag = String(tag || '').toLowerCase();
      const filtered = this.images.filter(img => 
          Array.isArray(img.tags) && img.tags.some(t => String(t || '').toLowerCase() === selectedTag)
      );
      if (filtered.length > 0) {
        this.showImageByIndex(0);
        // Aktualisiere UI
        this.updateTagButtons();
      }
    }

    updateTagButtons() {
      document.querySelectorAll('.tag-button').forEach(btn => {
          const tag = String(btn.dataset.tag || '').toLowerCase();
          if (this.selectedTags.has(tag)) {
          btn.classList.add('active');
        } else {
          btn.classList.remove('active');
        }
      });
    }

  showImageDetail(img) {
    // Öffne Detail-Ansicht und springe zum Index der Anzeige-Liste
    const photosToShow = this.getModalPhotosToShow();
    const idx = photosToShow.findIndex((it) => it.id === img.id);
    this.showImageByIndex(idx >= 0 ? idx : 0);
  }

  showImageByIndex(index) {
    if (index == null) return;

    const photosToShow = this.getModalPhotosToShow();
    const len = photosToShow.length;
    if (len === 0) {
      this.updateModalNavigation(0, 0);
      return;
    }

    const idx = Math.max(0, Math.min(index, len - 1));
    this.currentPhotoIndex = idx;

    const img = photosToShow[idx];
    if (!img) return;
    this.currentModalImage = img;

    const modal = document.getElementById('image-modal') || this.createModal();
    modal.classList.add('active');

    // Fülle Inhalte
    const modalImage = document.getElementById('modal-image');
    const preferredSrc = this.getPreferredWebImagePath(img.filename);
    const fallbackSrc = `images/${img.filename}`;

    if (modalImage) {
      modalImage.onerror = () => {
        if (modalImage.src.endsWith('.webp')) {
          modalImage.onerror = null;
          modalImage.src = fallbackSrc;
        }
      };
      modalImage.src = preferredSrc;
    }

    document.getElementById('modal-title').textContent = img.title;
    document.getElementById('modal-description').textContent = img.description;
    const modalDay = document.getElementById('modal-day');
    if (modalDay) {
      if (img.day) {
        modalDay.textContent = `Tag: ${img.day}`;
        modalDay.style.display = '';
      } else {
        modalDay.textContent = '';
        modalDay.style.display = 'none';
      }
    }
    document.getElementById('modal-tags').innerHTML = img.tags
      .map(tag => `<span class="modal-tag">${tag}</span>`)
      .join('');

    this.updateConsentFilenameHint();
    this.updateDownloadUi();
    this.refreshDownloadAuthStatus();
    this.updateModalNavigation(len, idx);
  }

  nextImage() {
    const photosToShow = this.getModalPhotosToShow();
    if (photosToShow.length === 0) return;

    const current = this.currentPhotoIndex == null ? 0 : this.currentPhotoIndex;
    if (current >= photosToShow.length - 1) {
      this.updateModalNavigation(photosToShow.length, current);
      return;
    }

    this.showImageByIndex(current + 1);
  }

  prevImage() {
    const photosToShow = this.getModalPhotosToShow();
    if (photosToShow.length === 0) return;

    const current = this.currentPhotoIndex == null ? 0 : this.currentPhotoIndex;
    if (current <= 0) {
      this.updateModalNavigation(photosToShow.length, current);
      return;
    }

    this.showImageByIndex(current - 1);
  }

  getModalPhotosToShow() {
    if (this.selectedTags.size === 0) {
      return this.images;
    }

    return this.images.filter((img) =>
      Array.isArray(img.tags) && img.tags.some((tag) => this.selectedTags.has(String(tag || '').toLowerCase()))
    );
  }

  updateModalNavigation(total, currentIndex) {
    const prevBtn = document.querySelector('#image-modal .modal-prev');
    const nextBtn = document.querySelector('#image-modal .modal-next');
    if (!prevBtn || !nextBtn) {
      return;
    }

    const hasPrev = total > 1 && currentIndex > 0;
    const hasNext = total > 1 && currentIndex < total - 1;

    prevBtn.hidden = !hasPrev;
    prevBtn.disabled = !hasPrev;
    prevBtn.setAttribute('aria-hidden', String(!hasPrev));

    nextBtn.hidden = !hasNext;
    nextBtn.disabled = !hasNext;
    nextBtn.setAttribute('aria-hidden', String(!hasNext));
  }
  
  createModal() {
    const modal = document.createElement('div');
    modal.id = 'image-modal';
    modal.className = 'image-modal';
    modal.innerHTML = `
      <div class="modal-content">
        <button class="modal-back">←</button>
        <button class="modal-close">&times;</button>
        <button class="modal-prev modal-nav">◀</button>
        <button class="modal-next modal-nav">▶</button>
        <img id="modal-image" src="" alt="Bild">
        <div class="modal-info">
          <h2 id="modal-title"></h2>
          <p id="modal-description"></p>
          <p id="modal-day"></p>
          <div id="modal-tags"></div>
          <div class="modal-actions">
            <button id="modal-download" class="modal-download" type="button">Download anfragen</button>
          </div>
          <p id="modal-download-status" class="modal-download-status"></p>
          <div id="modal-consent-panel" class="modal-consent-panel" hidden>
            <p class="modal-consent-title">Nutzungseinwilligung fuer Download</p>
            <p id="modal-consent-filename" class="modal-consent-filename"></p>
            <label class="modal-consent-label" for="modal-consent-email">E-Mail fuer den Download-Code</label>
            <input id="modal-consent-email" class="modal-consent-input" type="email" placeholder="name@beispiel.ch" autocomplete="email">

            <div class="modal-consent-checks">
              <label><input type="checkbox" id="consent-noncommercial"> Keine kommerzielle Nutzung</label>
              <label><input type="checkbox" id="consent-nomodification"> Keine Bearbeitung oder Manipulation der Fotos</label>
              <label><input type="checkbox" id="consent-privacy"> Datenschutzrichtlinien werden eingehalten</label>
              <label><input type="checkbox" id="consent-credit"> Fotografin wird genannt</label>
              <label><input type="checkbox" id="consent-legal"> Ich akzeptiere alle rechtlichen Bedingungen</label>
            </div>

            <button id="modal-send-code" class="modal-download" type="button">Code per Mail senden</button>

            <div id="modal-verify-wrap" class="modal-verify-wrap" hidden>
              <label class="modal-consent-label" for="modal-verify-code">Code aus der E-Mail</label>
              <input id="modal-verify-code" class="modal-consent-input" type="text" placeholder="6-stelliger Code" autocomplete="one-time-code">
              <button id="modal-verify-code-btn" class="modal-download" type="button">Code pruefen und Download starten</button>
            </div>
          </div>
        </div>
      </div>
    `;
    
    modal.querySelector('.modal-close').addEventListener('click', () => {
      modal.classList.remove('active');
      // return focus to canvas
      if (this.canvas && typeof this.canvas.focus === 'function') this.canvas.focus();
    });
    const backBtn = modal.querySelector('.modal-back');
    if (backBtn) {
      backBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        modal.classList.remove('active');
        if (this.canvas && typeof this.canvas.focus === 'function') this.canvas.focus();
      });
    }
    modal.querySelector('.modal-next').addEventListener('click', (e) => {
      e.stopPropagation();
      this.nextImage();
    });
    modal.querySelector('.modal-prev').addEventListener('click', (e) => {
      e.stopPropagation();
      this.prevImage();
    });

    const downloadBtn = modal.querySelector('#modal-download');
    if (downloadBtn) {
      downloadBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        this.handleDownloadClick();
      });
    }

    const modalImage = modal.querySelector('#modal-image');
    if (modalImage) {
      modalImage.addEventListener('contextmenu', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.handleDownloadClick();
      });
    }

    const sendCodeBtn = modal.querySelector('#modal-send-code');
    if (sendCodeBtn) {
      sendCodeBtn.addEventListener('click', async (e) => {
        e.stopPropagation();
        await this.submitConsentRequest();
      });
    }

    const verifyBtn = modal.querySelector('#modal-verify-code-btn');
    if (verifyBtn) {
      verifyBtn.addEventListener('click', async (e) => {
        e.stopPropagation();
        await this.verifyConsentCodeAndDownload();
      });
    }
    
    modal.addEventListener('click', (e) => {
      if (e.target === modal) {
        modal.classList.remove('active');
      }
    });

    // Keyboard navigation
    document.addEventListener('keydown', (e) => {
      const m = document.getElementById('image-modal');
      if (!m || !m.classList.contains('active')) return;
      if (e.key === 'ArrowRight') this.nextImage();
      if (e.key === 'ArrowLeft') this.prevImage();
      if (e.key === 'Escape') m.classList.remove('active');
    });
    
    this.container.parentElement.appendChild(modal);
    return modal;
  }

  updateDownloadUi() {
    const downloadBtn = document.getElementById('modal-download');
    const status = document.getElementById('modal-download-status');
    if (!downloadBtn || !status) return;

    const unlocked = this.downloadAuthorized;
    downloadBtn.textContent = unlocked ? 'Download Bild' : 'Download anfragen';
    status.textContent = unlocked
      ? 'Download ist fuer diese Sitzung freigeschaltet.'
      : 'Vor dem Download: Einwilligung bestaetigen und Code aus E-Mail eingeben.';
  }

  async refreshDownloadAuthStatus() {
    try {
      const response = await fetch(this.downloadAuthStatusEndpoint, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      });
      if (!response.ok) {
        this.downloadAuthorized = false;
      } else {
        const payload = await response.json();
        this.downloadAuthorized = !!payload.authorized;
      }
    } catch (error) {
      this.downloadAuthorized = false;
    }
    this.updateDownloadUi();
  }

  async handleDownloadClick() {
    if (!this.currentModalImage) return;

    if (this.downloadAuthorized) {
      this.updateDownloadUi();
      this.startDownload();
      return;
    }

    this.showConsentPanel();
  }

  startDownload() {
    if (!this.currentModalImage) return;
    const target = `${this.downloadEndpoint}?file=${encodeURIComponent(this.currentModalImage.filename)}`;
    const link = document.createElement('a');
    link.href = target;
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    link.remove();
  }

  showConsentPanel() {
    const panel = document.getElementById('modal-consent-panel');
    if (!panel) return;
    panel.hidden = false;
    this.updateConsentFilenameHint();
  }

  hideConsentPanel() {
    const panel = document.getElementById('modal-consent-panel');
    const verifyWrap = document.getElementById('modal-verify-wrap');
    const codeInput = document.getElementById('modal-verify-code');
    if (panel) panel.hidden = true;
    if (verifyWrap) verifyWrap.hidden = true;
    if (codeInput) codeInput.value = '';
  }

  updateConsentFilenameHint() {
    const hint = document.getElementById('modal-consent-filename');
    if (!hint || !this.currentModalImage) return;
    hint.textContent = `Ausgewaehltes Bild: ${this.currentModalImage.filename}`;
  }

  setDownloadStatus(message, isError = false) {
    const status = document.getElementById('modal-download-status');
    if (!status) return;
    status.textContent = message;
    status.style.color = isError ? '#ff9f9f' : 'rgba(245, 245, 245, 0.8)';
  }

  getConsentPayload() {
    return {
      nonCommercial: !!document.getElementById('consent-noncommercial')?.checked,
      noModification: !!document.getElementById('consent-nomodification')?.checked,
      privacyCompliant: !!document.getElementById('consent-privacy')?.checked,
      photographerCredit: !!document.getElementById('consent-credit')?.checked,
      legalAccepted: !!document.getElementById('consent-legal')?.checked
    };
  }

  async submitConsentRequest() {
    if (!this.currentModalImage) return;

    const emailInput = document.getElementById('modal-consent-email');
    const verifyWrap = document.getElementById('modal-verify-wrap');
    const email = (emailInput?.value || '').trim().toLowerCase();
    const consent = this.getConsentPayload();

    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      this.setDownloadStatus('Bitte eine gueltige E-Mail-Adresse eingeben.', true);
      return;
    }

    if (!Object.values(consent).every(Boolean)) {
      this.setDownloadStatus('Bitte alle Einwilligungsfelder aktivieren.', true);
      return;
    }

    try {
      const response = await fetch(this.downloadConsentMailEndpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify({
          email,
          filename: this.currentModalImage.filename,
          consent
        })
      });

      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok) {
        this.setDownloadStatus(payload.message || 'Code konnte nicht versendet werden.', true);
        return;
      }

      this.pendingDownloadEmail = email;
      if (verifyWrap) verifyWrap.hidden = false;
      this.setDownloadStatus('Code wurde per E-Mail gesendet. Bitte eingeben und bestaetigen.');
    } catch (error) {
      this.setDownloadStatus('Fehler beim Versenden des Codes.', true);
    }
  }

  async verifyConsentCodeAndDownload() {
    if (!this.currentModalImage) return;

    const emailInput = document.getElementById('modal-consent-email');
    const codeInput = document.getElementById('modal-verify-code');
    const email = (emailInput?.value || this.pendingDownloadEmail || '').trim().toLowerCase();
    const code = (codeInput?.value || '').trim();

    if (!email || !code) {
      this.setDownloadStatus('Bitte E-Mail und Code eingeben.', true);
      return;
    }

    try {
      const response = await fetch(this.downloadVerifyCodeEndpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify({
          email,
          code,
          filename: this.currentModalImage.filename
        })
      });

      const payload = await response.json().catch(() => ({}));
      if (!response.ok || !payload.ok || !payload.authorized) {
        this.setDownloadStatus(payload.message || 'Code ungueltig oder abgelaufen.', true);
        return;
      }

      this.downloadAuthorized = true;
      this.hideConsentPanel();
      this.updateDownloadUi();
      this.setDownloadStatus('Freigabe erfolgreich. Download startet.');
      this.startDownload();
    } catch (error) {
      this.setDownloadStatus('Code-Pruefung fehlgeschlagen.', true);
    }
  }

  getPreferredWebImagePath(filename) {
    if (!filename || typeof filename !== 'string') {
      return '';
    }

    const lower = filename.toLowerCase();
    if (lower.endsWith('.jpg') || lower.endsWith('.jpeg')) {
      const base = filename.replace(/\.[^.]+$/, '');
      return `images/${base}.webp`;
    }

    return `images/${filename}`;
  }
}

// Start robustly for both static and dynamically loaded scripts.
function bootImageUniverse() {
  window.__imageUniverse = new ImageUniverse('universe-container');
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootImageUniverse);
} else {
  bootImageUniverse();
}

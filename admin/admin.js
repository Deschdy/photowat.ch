// Admin Panel JavaScript
// Verwalte Fotos: hochladen, bearbeiten, löschen

class AdminPanel {
  constructor() {
    this.photos = [...images]; // Laden aus data.js
    this.init();
  }
  
  init() {
    this.setupEventListeners();
    this.renderPhotosList();
  }
  
  setupEventListeners() {
    const form = document.getElementById('upload-form');
    form.addEventListener('submit', (e) => this.handleUpload(e));
  }
  
  handleUpload(e) {
    e.preventDefault();
    
    const fileInput = document.getElementById('file-input');
    const titleInput = document.getElementById('title-input');
    const descriptionInput = document.getElementById('description-input');
    const dayInput = document.getElementById('day-input');
    const tagsInput = document.getElementById('tags-input');
    
    const file = fileInput.files[0];
    if (!file) {
      this.showMessage('Bitte wähle ein Bild aus', 'error');
      return;
    }
    
    // Erstelle neue Foto-Eintrag
    const newPhoto = {
      id: Math.max(...this.photos.map(p => p.id), 0) + 1,
      title: titleInput.value,
      filename: file.name,
      description: descriptionInput.value,
      tags: tagsInput.value.split(',').map(t => t.trim().toLowerCase()).filter(t => t),
      day: dayInput.value,
      created: new Date().toISOString().split('T')[0]
    };
    
    // Speichere lokal (im echten Setup würde das zum Server gehen)
    this.photos.push(newPhoto);
    this.saveToLocalStorage();
    
    // Zeige Erfolg
    this.showMessage(`✅ Foto "${newPhoto.title}" hinzugefügt!`, 'success');
    
    // Leere Form
    document.getElementById('upload-form').reset();
    
    // Re-render Liste
    this.renderPhotosList();
  }
  
  renderPhotosList() {
    const container = document.getElementById('photos-list');
    
    if (this.photos.length === 0) {
      container.innerHTML = `
        <div class="empty-state">
          <div class="empty-state-icon">📷</div>
          <p>Noch keine Fotos hochgeladen. Starten Sie oben!</p>
        </div>
      `;
      return;
    }
    
    container.innerHTML = this.photos.map(photo => `
      <div class="photo-card">
        <img src="../images/${photo.filename}" alt="${photo.title}" class="photo-card-image" onerror="this.style.opacity='0.3'">
        <div class="photo-card-content">
          <div class="photo-card-title">${photo.title}</div>
          <div class="photo-card-day">📅 ${photo.day}</div>
          <div class="photo-card-tags">
            ${photo.tags.map(tag => `<span class="photo-tag">${tag}</span>`).join('')}
          </div>
          <p style="font-size: 0.85rem; color: rgba(255,255,255,0.5); flex: 1;">
            ${photo.description || 'Keine Beschreibung'}
          </p>
          <div class="photo-card-actions">
            <button class="btn-small" onclick="adminPanel.editPhoto(${photo.id})">✏️ Bearbeiten</button>
            <button class="btn-small btn-delete" onclick="adminPanel.deletePhoto(${photo.id})">🗑️ Löschen</button>
          </div>
        </div>
      </div>
    `).join('');
  }
  
  editPhoto(photoId) {
    const photo = this.photos.find(p => p.id === photoId);
    if (!photo) return;
    
    // Vereinfachte Bearbeitung - in echtem System würde es ein Modal geben
    const newTitle = prompt('Neuer Titel:', photo.title);
    if (newTitle !== null && newTitle.trim()) {
      photo.title = newTitle.trim();
      this.saveToLocalStorage();
      this.renderPhotosList();
      this.showMessage('✅ Foto aktualisiert!', 'success');
    }
  }
  
  deletePhoto(photoId) {
    if (confirm('Sind Sie sicher, dass Sie dieses Foto löschen möchten?')) {
      this.photos = this.photos.filter(p => p.id !== photoId);
      this.saveToLocalStorage();
      this.renderPhotosList();
      this.showMessage('✅ Foto gelöscht!', 'success');
    }
  }
  
  saveToLocalStorage() {
    localStorage.setItem('jodlerfest_photos', JSON.stringify(this.photos));
  }
  
  loadFromLocalStorage() {
    const saved = localStorage.getItem('jodlerfest_photos');
    if (saved) {
      try {
        this.photos = JSON.parse(saved);
      } catch (e) {
        console.error('Fehler beim Laden aus localStorage:', e);
      }
    }
  }
  
  showMessage(text, type) {
    const messageDiv = document.createElement('div');
    messageDiv.className = `message ${type}`;
    messageDiv.textContent = text;
    
    const container = document.querySelector('.admin-section');
    container.insertBefore(messageDiv, container.firstChild);
    
    // Auto-entfernen nach 5 Sekunden
    setTimeout(() => messageDiv.remove(), 5000);
  }
}

// Initialisiere Admin Panel
let adminPanel;
document.addEventListener('DOMContentLoaded', () => {
  adminPanel = new AdminPanel();
});

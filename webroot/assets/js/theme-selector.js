/**
 * PDNS Console - Appearance (light / dark) control.
 *
 * One implementation, replacing the two theme-name pickers that used
 * to live here and in header.php. The user-facing choice is a
 * traditional light/dark mode:
 *   - Light  - always light
 *   - Dark   - always dark
 *   - System - follow the device's light/dark setting (the default)
 * Which stylesheets back the light and dark modes is a backend detail
 * (see Settings::setThemeMode); no theme names appear in this UI.
 */

const APPEARANCE_MODES = [
    { key: 'light', label: 'Light', icon: 'bi-sun', hint: 'Always use the light appearance' },
    { key: 'dark', label: 'Dark', icon: 'bi-moon-stars', hint: 'Always use the dark appearance' },
    { key: 'auto', label: 'System', icon: 'bi-circle-half', hint: 'Follow your device setting' }
];

function showThemeSelector() {
    fetch('api/theme.php')
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                throw new Error(data.error || 'Failed to load appearance settings');
            }
            renderAppearanceModal(data.mode || 'auto');
        })
        .catch(error => {
            console.error('Appearance load error:', error);
            if (typeof showAlert === 'function') {
                showAlert('danger', 'Error loading appearance settings. Please try again.');
            } else {
                alert('Error loading appearance settings. Please try again.');
            }
        });
}

// Backwards-compatible alias: older markup calls this name.
function toggleTheme() {
    showThemeSelector();
}

function renderAppearanceModal(currentMode) {
    const options = APPEARANCE_MODES.map(mode => {
        const active = mode.key === currentMode;
        return `
            <button type="button"
                    class="list-group-item list-group-item-action d-flex align-items-center ${active ? 'active' : ''}"
                    data-appearance-mode="${mode.key}">
                <i class="bi ${mode.icon} fs-5 me-3"></i>
                <span class="flex-grow-1 text-start">
                    <span class="d-block fw-semibold">${mode.label}</span>
                    <small class="${active ? '' : 'text-muted'}">${mode.hint}</small>
                </span>
                ${active ? '<i class="bi bi-check-lg fs-5"></i>' : ''}
            </button>`;
    }).join('');

    const modalHtml = `
        <div class="modal fade" id="themeModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-circle-half me-2"></i>Appearance
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="list-group">
                            ${options}
                        </div>
                        <div class="alert alert-info mt-3 mb-0">
                            <i class="bi bi-info-circle me-2"></i>
                            Changes apply immediately and are saved automatically.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    `;

    const existingModal = document.getElementById('themeModal');
    if (existingModal) {
        existingModal.remove();
    }
    document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());

    document.body.insertAdjacentHTML('beforeend', modalHtml);

    const modal = new bootstrap.Modal(document.getElementById('themeModal'));
    modal.show();

    document.querySelectorAll('[data-appearance-mode]').forEach(btn => {
        btn.addEventListener('click', function () {
            setAppearanceMode(this.getAttribute('data-appearance-mode'), this);
        });
    });
}

function setAppearanceMode(mode, btn) {
    const original = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Applying...';
    btn.disabled = true;

    fetch('api/theme.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ mode: mode })
    })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                throw new Error(data.error || 'Failed to save appearance');
            }
            // Reload so the server renders the matching stylesheet and
            // every page state (including System mode) is consistent.
            location.reload();
        })
        .catch(error => {
            console.error('Appearance save error:', error);
            btn.innerHTML = original;
            btn.disabled = false;
            if (typeof showAlert === 'function') {
                showAlert('danger', 'Error saving appearance: ' + error.message);
            } else {
                alert('Error saving appearance: ' + error.message);
            }
        });
}

document.addEventListener('DOMContentLoaded', function () {
    // Bind appearance buttons that don't already call
    // showThemeSelector() inline (e.g. the admin dashboard's button).
    document.querySelectorAll('#theme-toggle-btn, [data-appearance-toggle]').forEach(btn => {
        if (!btn.hasAttribute('onclick')) {
            btn.addEventListener('click', showThemeSelector);
        }
    });
});

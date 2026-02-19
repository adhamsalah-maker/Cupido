import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        console.log('[profile-validation] Contrôleur connecté');

        // Utiliser un petit délai pour laisser le DOM se stabiliser (Turbo)
        setTimeout(() => this._init(), 50);
    }

    _init() {
        const el = this.element;

        // --- Champs du formulaire profil ---
        this.prenomInput = el.querySelector('[id$="_prenom"]') || document.querySelector('[name="profile_form[prenom]"]');
        this.villeInput = document.getElementById('input-ville') || el.querySelector('[id$="_ville"]') || document.querySelector('[name="profile_form[ville]"]');
        this.latitudeInput = document.getElementById('input-latitude') || el.querySelector('[id$="_latitude"]') || document.querySelector('[name="profile_form[latitude]"]');
        this.longitudeInput = document.getElementById('input-longitude') || el.querySelector('[id$="_longitude"]') || document.querySelector('[name="profile_form[longitude]"]');

        // --- Champs du formulaire mot de passe ---
        this.currentPasswordInput = el.querySelector('[id$="_currentPassword"]') || document.querySelector('[name="change_password_form[currentPassword]"]');
        this.newPasswordInput = el.querySelector('[id$="_plainPassword_first"]') || document.querySelector('[name="change_password_form[plainPassword][first]"]');
        this.confirmPasswordInput = el.querySelector('[id$="_plainPassword_second"]') || document.querySelector('[name="change_password_form[plainPassword][second]"]');

        // --- Formulaires ---
        // Note: le passwordForm est imbriqué dans le profileForm (HTML ne supporte pas les forms imbriqués)
        // On détecte les boutons submit séparément
        this.profileForm = this.prenomInput?.closest('form');
        this.passwordSubmitBtn = el.querySelector('.border-red-600[type="submit"]');

        console.log('[profile-validation] prenomInput:', !!this.prenomInput);
        console.log('[profile-validation] villeInput:', !!this.villeInput);
        console.log('[profile-validation] currentPasswordInput:', !!this.currentPasswordInput);
        console.log('[profile-validation] newPasswordInput:', !!this.newPasswordInput);
        console.log('[profile-validation] profileForm:', !!this.profileForm);

        // === Validation dynamique en temps réel ===

        // Prénom
        if (this.prenomInput) {
            this.prenomInput.addEventListener('input', () => this._validatePrenom());
        }

        // Ville
        if (this.villeInput) {
            this.villeInput.addEventListener('input', () => this._validateVille());
            this.villeInput.addEventListener('change', () => this._validateVille());
        }

        // Mot de passe actuel
        if (this.currentPasswordInput) {
            this.currentPasswordInput.addEventListener('input', () => this._validateCurrentPassword());
        }

        // Nouveau mot de passe
        if (this.newPasswordInput) {
            this.newPasswordInput.addEventListener('input', () => {
                this._validateNewPassword();
                if (this.confirmPasswordInput && this.confirmPasswordInput.value.length > 0) {
                    this._validateConfirmPassword();
                }
            });
        }

        // Confirmation nouveau mot de passe
        if (this.confirmPasswordInput) {
            this.confirmPasswordInput.addEventListener('input', () => this._validateConfirmPassword());
        }

        // === Validation au submit du formulaire profil ===
        if (this.profileForm) {
            this.profileForm.addEventListener('submit', (e) => {
                // Déterminer quel bouton a été cliqué
                const submitter = e.submitter;

                // Si c'est le bouton du mot de passe
                if (submitter && submitter === this.passwordSubmitBtn) {
                    const currentOk = this._validateCurrentPassword();
                    const newOk = this._validateNewPassword();
                    const confirmOk = this._validateConfirmPassword();

                    if (!currentOk || !newOk || !confirmOk) {
                        e.preventDefault();
                    }
                    return;
                }

                // Sinon c'est le bouton du profil
                const prenomOk = this._validatePrenom();
                const villeOk = this._validateVille();
                const centresOk = this._validateCentresInteret();

                if (!prenomOk || !villeOk || !centresOk) {
                    e.preventDefault();
                }
            });
        }
    }

    // --- Validations ---

    _validatePrenom() {
        if (!this.prenomInput) return true;
        const prenom = this.prenomInput.value.trim();
        if (!prenom || !/^[A-Za-zÀ-ÿ\-]+$/.test(prenom)) {
            this._showError(this.prenomInput, 'Le prénom ne doit contenir que des lettres et des traits d\'union.');
            return false;
        }
        this._clearError(this.prenomInput);
        return true;
    }

    _validateVille() {
        if (!this.villeInput) return true;
        const ville = this.villeInput.value.trim();
        if (!ville) {
            this._showErrorAbove(this.villeInput, 'Veuillez entrer une ville.');
            return false;
        }
        const lat = this.latitudeInput ? this.latitudeInput.value : '';
        const lon = this.longitudeInput ? this.longitudeInput.value : '';
        const villeValidee = this.villeInput.dataset.villeValidee;
        if (!lat || !lon || villeValidee !== 'true') {
            this._showErrorAbove(this.villeInput, 'Veuillez sélectionner une ville depuis la liste de suggestions ou utiliser la géolocalisation.');
            return false;
        }
        this._clearError(this.villeInput);
        return true;
    }

    _validateCentresInteret() {
        const container = document.getElementById('centresInteretSelectiones');
        if (!container) return true;
        const items = container.querySelectorAll('[data-ci-id]');
        if (items.length === 0) {
            const noCi = document.getElementById('noCentreInteret');
            if (noCi) {
                noCi.textContent = 'Vous devez avoir au moins un centre d\'intérêt.';
                noCi.classList.remove('hidden');
                noCi.classList.add('text-red-700', 'font-bold');
            }
            return false;
        }
        return true;
    }

    _validateCurrentPassword() {
        if (!this.currentPasswordInput) return true;
        const value = this.currentPasswordInput.value;
        if (!value || value.length === 0) {
            this._showError(this.currentPasswordInput, 'Veuillez entrer votre mot de passe actuel.');
            return false;
        }
        this._clearError(this.currentPasswordInput);
        return true;
    }

    _validateNewPassword() {
        if (!this.newPasswordInput) return true;
        const password = this.newPasswordInput.value;
        if (password.length < 8) {
            this._showError(this.newPasswordInput, 'Le mot de passe doit comporter au moins 8 caractères.');
            return false;
        }
        this._clearError(this.newPasswordInput);
        return true;
    }

    _validateConfirmPassword() {
        if (!this.confirmPasswordInput || !this.newPasswordInput) return true;
        const password = this.newPasswordInput.value;
        const confirm = this.confirmPasswordInput.value;
        if (confirm.length === 0) {
            this._showError(this.confirmPasswordInput, 'Veuillez confirmer votre mot de passe.');
            return false;
        }
        if (password !== confirm) {
            this._showError(this.confirmPasswordInput, 'Les mots de passe ne correspondent pas.');
            return false;
        }
        this._clearError(this.confirmPasswordInput);
        return true;
    }

    // --- Affichage / suppression des erreurs ---

    _showError(element, message) {
        this._clearError(element);
        element.classList.add('border-red-500');
        const errorDiv = document.createElement('div');
        errorDiv.className = 'validation-error text-red-700 text-xs font-mono mt-1 mb-1 font-bold';
        errorDiv.textContent = message;
        element.parentNode.insertBefore(errorDiv, element.nextSibling);
    }

    _showErrorAbove(element, message) {
        this._clearError(element);
        element.classList.add('border-red-500');
        const errorDiv = document.createElement('div');
        errorDiv.className = 'validation-error text-red-700 text-xs font-mono mt-1 mb-1 font-bold';
        errorDiv.textContent = message;
        element.parentNode.insertBefore(errorDiv, element.parentNode.firstChild);
    }

    _clearError(element) {
        element.classList.remove('border-red-500');
        const errors = element.parentNode.querySelectorAll('.validation-error');
        errors.forEach(err => err.remove());
    }
}


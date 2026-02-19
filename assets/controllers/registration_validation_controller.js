import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        this.prenomInput = this.element.querySelector('[name="registration_form[prenom]"]');
        this.emailInput = this.element.querySelector('[name="registration_form[email]"]');
        this.dateNaissanceInput = this.element.querySelector('[name="registration_form[dateNaissance]"]');
        this.villeInput = this.element.querySelector('[name="registration_form[ville]"]');
        this.latitudeInput = this.element.querySelector('[name="registration_form[latitude]"]');
        this.longitudeInput = this.element.querySelector('[name="registration_form[longitude]"]');
        this.passwordInput = this.element.querySelector('[name="registration_form[plainPassword][first]"]');
        this.passwordConfirmInput = this.element.querySelector('[name="registration_form[plainPassword][second]"]');
        this.centreCheckboxes = this.element.querySelectorAll('input[name="registration_form[centresInteret][]"]');
        this.centreContainer = this.element.querySelector('input[name="registration_form[centresInteret][]"]')?.closest('div.flex.flex-wrap');
        this.genreInput = this.element.querySelector('[name="registration_form[genre]"]');

        // --- Validation dynamique en temps réel ---
        if (this.prenomInput) {
            this.prenomInput.addEventListener('input', () => this._validatePrenom());
        }

        if (this.emailInput) {
            this.emailInput.addEventListener('input', () => this._validateEmail());
        }

        if (this.dateNaissanceInput) {
            this.dateNaissanceInput.addEventListener('input', () => this._validateDateNaissance());
            this.dateNaissanceInput.addEventListener('change', () => this._validateDateNaissance());
        }

        if (this.villeInput) {
            this.villeInput.addEventListener('input', () => this._validateVille());
            this.villeInput.addEventListener('change', () => this._validateVille());
        }

        if (this.passwordInput) {
            this.passwordInput.addEventListener('input', () => {
                this._validatePassword();
                // Re-valider la confirmation si elle a déjà été remplie
                if (this.passwordConfirmInput && this.passwordConfirmInput.value.length > 0) {
                    this._validatePasswordConfirm();
                }
            });
        }

        if (this.passwordConfirmInput) {
            this.passwordConfirmInput.addEventListener('input', () => this._validatePasswordConfirm());
        }

        this.centreCheckboxes.forEach(cb => {
            cb.addEventListener('change', () => this._validateCentres());
        });

        if (this.genreInput) {
            this.genreInput.addEventListener('change', () => this._validateGenre());
        }

        // Afficher les erreurs dès le chargement
        this._validateCentres();
        this._validateGenre();

        // --- Validation au submit (filet de sécurité) ---
        this.element.addEventListener('submit', (e) => {
            const prenomOk = this._validatePrenom();
            const emailOk = this._validateEmail();
            const dateNaissanceOk = this._validateDateNaissance();
            const villeOk = this._validateVille();
            const genreOk = this._validateGenre();
            const passwordOk = this._validatePassword();
            const passwordConfirmOk = this._validatePasswordConfirm();
            const centresOk = this._validateCentres();

            if (!prenomOk || !emailOk || !dateNaissanceOk || !villeOk || !genreOk || !passwordOk || !passwordConfirmOk || !centresOk) {
                e.preventDefault();
            }
        });
    }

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

    _validateEmail() {
        if (!this.emailInput) return true;
        const email = this.emailInput.value.trim();
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            this._showError(this.emailInput, 'Veuillez entrer une adresse email valide.');
            return false;
        }
        this._clearError(this.emailInput);
        return true;
    }

    _validateDateNaissance() {
        if (!this.dateNaissanceInput) return true;
        const value = this.dateNaissanceInput.value;
        if (!value) {
            this._showError(this.dateNaissanceInput, 'Veuillez entrer votre date de naissance.');
            return false;
        }
        const dateNaissance = new Date(value);
        const today = new Date();
        let age = today.getFullYear() - dateNaissance.getFullYear();
        const monthDiff = today.getMonth() - dateNaissance.getMonth();
        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < dateNaissance.getDate())) {
            age--;
        }
        if (age < 18) {
            this._showError(this.dateNaissanceInput, 'Vous devez avoir au moins 18 ans.');
            return false;
        }
        if (age > 116) {
            this._showError(this.dateNaissanceInput, 'L\'âge maximum autorisé est de 116 ans.');
            return false;
        }
        this._clearError(this.dateNaissanceInput);
        return true;
    }

    _validateVille() {
        if (!this.villeInput) return true;
        const ville = this.villeInput.value.trim();
        if (!ville) {
            this._showError(this.villeInput, 'Veuillez entrer une ville.');
            return false;
        }
        // Vérifier que la ville a été sélectionnée depuis la liste ou via géolocalisation
        const lat = this.latitudeInput ? this.latitudeInput.value : '';
        const lon = this.longitudeInput ? this.longitudeInput.value : '';
        const villeValidee = this.villeInput.dataset.villeValidee;
        if (!lat || !lon || villeValidee !== 'true') {
            this._showError(this.villeInput, 'Veuillez sélectionner une ville depuis la liste de suggestions ou utiliser la géolocalisation.');
            return false;
        }
        this._clearError(this.villeInput);
        return true;
    }

    _validateGenre() {
        if (!this.genreInput) return true;
        const genre = this.genreInput.value;
        if (!genre || genre === '' || genre === 'placeholder') {
            this._showError(this.genreInput, 'Veuillez sélectionner un genre.');
            return false;
        }
        this._clearError(this.genreInput);
        return true;
    }

    _validatePassword() {
        if (!this.passwordInput) return true;
        const password = this.passwordInput.value;
        if (password.length < 8) {
            this._showError(this.passwordInput, 'Le mot de passe doit comporter au moins 8 caractères.');
            return false;
        }
        this._clearError(this.passwordInput);
        return true;
    }

    _validatePasswordConfirm() {
        if (!this.passwordConfirmInput || !this.passwordInput) return true;
        const password = this.passwordInput.value;
        const confirm = this.passwordConfirmInput.value;
        if (confirm.length === 0) {
            this._showError(this.passwordConfirmInput, 'Veuillez confirmer votre mot de passe.');
            return false;
        }
        if (password !== confirm) {
            this._showError(this.passwordConfirmInput, 'Les mots de passe ne correspondent pas.');
            return false;
        }
        this._clearError(this.passwordConfirmInput);
        return true;
    }

    _validateCentres() {
        const coches = this.element.querySelectorAll('input[name="registration_form[centresInteret][]"]:checked');
        if (coches.length === 0) {
            if (this.centreContainer) {
                this._showError(this.centreContainer, 'Veuillez sélectionner au moins un centre d\'intérêt.');
            }
            return false;
        }
        if (this.centreContainer) {
            this._clearError(this.centreContainer);
        }
        return true;
    }

    _showError(element, message) {
        // Supprimer l'erreur précédente sur cet élément avant d'en ajouter une nouvelle
        this._clearError(element);
        element.classList.add('border-red-500');
        const errorDiv = document.createElement('div');
        errorDiv.className = 'validation-error text-red-700 text-xs font-mono mt-1 mb-1 font-bold';
        errorDiv.textContent = message;

        // Afficher au-dessus du champ pour la ville, en dessous pour les autres
        if (element === this.villeInput) {
            element.parentNode.insertBefore(errorDiv, element.parentNode.firstChild);
        } else {
            element.parentNode.insertBefore(errorDiv, element.nextSibling);
        }
    }

    _clearError(element) {
        element.classList.remove('border-red-500');
        // Chercher l'erreur dans le parent (peut être avant ou après l'élément)
        const errors = element.parentNode.querySelectorAll('.validation-error');
        errors.forEach(err => err.remove());
    }
}

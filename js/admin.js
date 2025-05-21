console.log('Simple Role Based Pricing: admin.js chargé');

document.addEventListener('DOMContentLoaded', function() {
    console.log('Simple Role Based Pricing: DOM chargé');
    const form = document.getElementById('mainform');
    const saveButton = form.querySelector('.woocommerce-save-button');

    if (!form || !saveButton) {
        console.error('Simple Role Based Pricing: Formulaire ou bouton de sauvegarde introuvable');
        return;
    }

    saveButton.removeAttribute('disabled');
    console.log('Simple Role Based Pricing: Bouton de sauvegarde activé au chargement');

    form.addEventListener('change', function(event) {
        saveButton.removeAttribute('disabled');
        console.log('Simple Role Based Pricing: Changement détecté dans le formulaire', event.target);
    });

    form.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
        checkbox.addEventListener('click', function() {
            saveButton.removeAttribute('disabled');
            console.log('Simple Role Based Pricing: Clic sur case à cocher', checkbox.id);
        });
    });

    form.querySelectorAll('select').forEach(select => {
        select.addEventListener('change', function() {
            saveButton.removeAttribute('disabled');
            console.log('Simple Role Based Pricing: Changement dans le menu déroulant', select.id);
        });
    });

    form.querySelectorAll('input[type="number"]').forEach(input => {
        input.addEventListener('input', function() {
            saveButton.removeAttribute('disabled');
            console.log('Simple Role Based Pricing: Saisie dans le champ numérique', input.id);
        });
    });

    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.target === saveButton && saveButton.hasAttribute('disabled')) {
                saveButton.removeAttribute('disabled');
                console.log('Simple Role Based Pricing: Attribut disabled réappliqué par React, supprimé à nouveau');
            }
        });
    });
    observer.observe(saveButton, { attributes: true });
});

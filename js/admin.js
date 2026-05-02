console.log('Simple Role Based Pricing: admin.js chargé');

document.addEventListener('DOMContentLoaded', function() {
    console.log('Simple Role Based Pricing: DOM chargé');

    const form = document.getElementById('mainform');
    const saveButton = form ? form.querySelector('.woocommerce-save-button') : null;
    const roleSelector = document.getElementById('simproba_role_selector');
    const applyToSelector = document.getElementById('simproba_apply_to');
    const categorySelectorContainer = document.getElementById('simproba_category_selector_container');
    const fieldsContainer = document.getElementById('simproba_role_fields_container');

    // Éléments Planning
    const planningWrapper = document.getElementById('simproba_planning_container');
    const planningContent = document.getElementById('simproba_planning_content');
    const toggleHeader = document.getElementById('simproba_planning_toggle');
    const inputDateStart = document.getElementById('simproba_display_date_start');
    const inputDateEnd = document.getElementById('simproba_display_date_end');

    if (!form || !saveButton || !roleSelector || !applyToSelector || !fieldsContainer) {
        console.error('Simple Role Based Pricing: Éléments critiques manquants');
        return;
    }

    const availableCategories = document.getElementById('available-categories')?.querySelector('ul');
    const selectedCategories = document.getElementById('selected-categories')?.querySelector('ul');

    function createCategoryRow(id, name, type, val, role) {
    const li = document.createElement('li');
    li.dataset.category = id;
    li.style.display = 'flex';
    li.style.alignItems = 'center';
    li.style.gap = '10px';
    li.style.marginBottom = '5px';

    li.innerHTML = `
        <span style="flex:1">${name}</span>
        <select class="cat-type" style="height:28px">
            <option value="global" ${type === 'global' ? 'selected' : ''}>${srbpL10n.global}</option>
            <option value="fixed" ${type === 'fixed' ? 'selected' : ''}>${srbpL10n.fixed}</option>
            <option value="percentage" ${type === 'percentage' ? 'selected' : ''}>${srbpL10n.percentage}</option>
            <option value="fixed_price" ${type === 'fixed_price' ? 'selected' : ''}>${srbpL10n.fixed_price}</option>
        </select>
        <input type="number" class="cat-discount-input" value="${val}" style="width:70px; height:28px;" step="0.01">
    `;

    li.querySelectorAll('input, select').forEach(el => {
        el.addEventListener('change', () => updateSettings(role));
    });
    return li;
}

    // --- RENDU DES CHAMPS ---
    function renderRoleFields(role) {
        const rulesInput = document.querySelector(`input[name="simproba_rules_${role}"]`);

        let settings = {
            enable: 'no',
            discount_type: 'percentage',
            discount_value: 0,
            categories: {}
        };

        try {
            if (rulesInput?.value) {
                const parsed = JSON.parse(rulesInput.value);
                settings = { ...settings, ...parsed };
            }
        } catch (e) { console.error("Erreur parsing rules", e); }

        const currentType = settings.global?.discount_type || settings.discount_type;
        const currentVal  = settings.global?.discount_value || settings.discount_value;

        fieldsContainer.innerHTML = `
            <div class="simproba-role-field">
                <label><span class="title">${role} ${srbpL10n.enable}</span>
                    <div class="toggle-switch">
                        <input type="checkbox" id="simproba_enable_${role}" ${settings.enable === 'yes' ? 'checked' : ''}>
                        <span class="slider"></span>
                    </div>
                </label>
            </div>
            <div class="simproba-role-field">
                <label><span class="title">${srbpL10n.discount_type}</span>
                    <select id="simproba_discount_type_${role}">
                        <option value="fixed" ${currentType === 'fixed' ? 'selected' : ''}>${srbpL10n.fixed}</option>
                        <option value="percentage" ${currentType === 'percentage' ? 'selected' : ''}>${srbpL10n.percentage}</option>
                        <option value="fixed_price" ${currentType === 'fixed_price' ? 'selected' : ''}>${srbpL10n.fixed_price}</option>
                    </select>
                </label>
            </div>
            <div class="simproba-role-field">
                <label><span class="title">${srbpL10n.discount_value}</span>
                    <input type="number" id="simproba_discount_value_${role}" value="${currentVal}" step="0.01">
                </label>
            </div>
        `;

        // Update Planning
        if (inputDateStart && inputDateEnd) {
            const dStart = settings.global?.date_start || settings.date_start || '';
            const dEnd   = settings.global?.date_end || settings.date_end || '';

            inputDateStart.value = dStart.replace(' ', 'T').substring(0, 16);
            inputDateEnd.value   = dEnd.replace(' ', 'T').substring(0, 16);

            // On affiche le bloc si l'une des deux dates existe
            planningContent.style.display = (dStart || dEnd) ? 'block' : 'none';
        }
        // Sync Catégories avec champs de montants spécifiques
        if (availableCategories && selectedCategories) {
            categorySelectorContainer.style.display = applyToSelector.value === 'categories' ? 'flex' : 'none';
            selectedCategories.innerHTML = '';

            Object.keys(settings.categories).forEach(id => {
                const sourceLi = availableCategories.querySelector(`li[data-category="${id}"]`);
                if (sourceLi) {
                    const catData = settings.categories[id];
                    // On gère l'ancien format (simple chiffre) ou le nouveau (objet)
                    const cType = (typeof catData === 'object') ? catData.type : 'global';
                    const cVal = (typeof catData === 'object') ? catData.value : catData;

                    const li = createCategoryRow(id, sourceLi.textContent.trim(), cType, cVal, role);
                    selectedCategories.appendChild(li);
                }
            });
        }

        document.getElementById(`simproba_enable_${role}`).addEventListener('change', () => updateSettings(role));
        document.getElementById(`simproba_discount_type_${role}`).addEventListener('change', () => updateSettings(role));
        document.getElementById(`simproba_discount_value_${role}`).addEventListener('input', () => updateSettings(role));

        // updateSettings(role);

    }

    // --- UPDATE DES INPUTS HIDDEN ---
function updateSettings(role) {
        const categoryData = {};
        if (selectedCategories) {
            selectedCategories.querySelectorAll('li').forEach(li => {
                categoryData[li.dataset.category] = {
                    type: li.querySelector('.cat-type').value,
                    value: parseFloat(li.querySelector('.cat-discount-input').value) || 0
                };
            });
        }

        const data = {
            enable: document.getElementById(`simproba_enable_${role}`)?.checked ? 'yes' : 'no',
            discount_type: document.getElementById(`simproba_discount_type_${role}`)?.value,
            discount_value: document.getElementById(`simproba_discount_value_${role}`)?.value,
            apply_to: applyToSelector.value,
            date_start: inputDateStart?.value || '',
            date_end: inputDateEnd?.value || '',
            categories: categoryData
        };

        let rulesInput = document.querySelector(`input[name="simproba_rules_${role}"]`);
        if (rulesInput) {
            rulesInput.value = JSON.stringify(data);
        }

        saveButton?.removeAttribute('disabled');
    }

    // --- GESTION DES CATÉGORIES (MOVE & CLICK) ---
  function moveCategories(direction) {
    const role = roleSelector.value;
    const fromList = direction === 'right' ? availableCategories : selectedCategories;
    const toList = direction === 'right' ? selectedCategories : availableCategories;

    Array.from(fromList.querySelectorAll('li.selected')).forEach(li => {
        li.classList.remove('selected');
        if (direction === 'right') {
            const id = li.dataset.category;
            const exists = toList.querySelector(`li[data-category="${id}"]`);
            
            if (!exists) {
                // ON UTILISE LA FONCTION DÉJÀ EXISTANTE ICI
                const name = li.textContent.trim();
                const newNode = createCategoryRow(id, name, 'global', 0, role);
                toList.appendChild(newNode);
            }
        } else {
            li.remove();
        }
    });
    updateSettings(role);
}

    if (availableCategories && selectedCategories) {
        [availableCategories, selectedCategories].forEach(list => {
            list.addEventListener('click', e => { if (e.target.tagName === 'LI') e.target.classList.toggle('selected'); });
        });
        document.querySelectorAll('.arrow-btn').forEach(btn => {
            btn.addEventListener('click', e => { e.preventDefault(); moveCategories(btn.dataset.direction); });
        });
    }

    // --- TOGGLE PLANNING BLINDÉ ---
    if (toggleHeader && planningContent) {
        toggleHeader.addEventListener('click', function(e) {
            e.preventDefault();
            const isHidden = planningContent.style.display === 'none' || getComputedStyle(planningContent).display === 'none';
            planningContent.style.display = isHidden ? 'block' : 'none';
            const icon = toggleHeader.querySelector('.toggle-icon');
            if (icon) icon.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
        });
    }

    // --- EVENTS GÉNÉRAUX ---
    // Remplacez la ligne 206 par ceci :
applyToSelector.addEventListener('change', () => {
    const role = roleSelector.value;
    // Mise à jour de la visibilité visuelle
    if (categorySelectorContainer) {
        categorySelectorContainer.style.display = applyToSelector.value === 'categories' ? 'flex' : 'none';
    }
    updateSettings(role);
});
    [inputDateStart, inputDateEnd].forEach(el => el?.addEventListener('change', () => updateSettings(roleSelector.value)));

    if (typeof jQuery !== 'undefined') {
        jQuery(roleSelector).on('change', function() { renderRoleFields(this.value); });
    } else {
        roleSelector.addEventListener('change', () => renderRoleFields(roleSelector.value));
    }

    form.addEventListener('submit', () => updateSettings(roleSelector.value));

    // Init
    if (roleSelector.value) renderRoleFields(roleSelector.value);
});

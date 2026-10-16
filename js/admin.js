console.log('Simple Role Based Pricing: admin.js chargé');

document.addEventListener('DOMContentLoaded', function() {
    console.log('Simple Role Based Pricing: DOM chargé');

    /* --- Sync panel info items avec les selects WC --- */
    function syncPanelInfo() {
        var roleEl    = document.getElementById('simproba_role_selector');
        var applyEl   = document.getElementById('simproba_apply_to');
        var roleVal   = document.getElementById('simproba-panel-role-value');
        var applyVal  = document.getElementById('simproba-panel-applyto-value');
        if (roleEl && roleVal) {
            roleVal.textContent = roleEl.options[roleEl.selectedIndex] ? roleEl.options[roleEl.selectedIndex].text : '—';
        }
        if (applyEl && applyVal) {
            applyVal.textContent = applyEl.options[applyEl.selectedIndex] ? applyEl.options[applyEl.selectedIndex].text : '—';
        }
    }
    syncPanelInfo();
    var _roleSelEl  = document.getElementById('simproba_role_selector');
    var _applySelEl = document.getElementById('simproba_apply_to');
    if (_roleSelEl)  _roleSelEl.addEventListener('change',  syncPanelInfo);
    if (_applySelEl) _applySelEl.addEventListener('change', syncPanelInfo);

    /* --- Options avancées : appliquées dès le changement (AJAX), sans bouton Enregistrer --- */
    (function() {
        var panel = document.getElementById('simproba-advanced-panel');
        var toggle = document.getElementById('simproba_advanced_mode');
        if (!panel || !toggle) return;
        var fields = panel.querySelector('.simproba-adv-fields');
        var status = document.getElementById('simproba-adv-status');
        var l10n = (typeof srbpL10n !== 'undefined') ? srbpL10n : {};
        var ajax = (typeof ajaxurl !== 'undefined') ? ajaxurl : '';
        var timer = null;

        function say(msg, isError) {
            if (!status) return;
            status.textContent = msg;
            status.className = 'simproba-adv-status' + (isError ? ' is-error' : ' is-ok');
            clearTimeout(timer);
            if (!isError) timer = setTimeout(function() { status.textContent = ''; }, 2500);
        }
        function showFields() {
            if (fields) fields.hidden = !toggle.checked;
        }
        function save() {
            var fd = new FormData();
            fd.append('action', 'simproba_save_advanced');
            fd.append('nonce', panel.getAttribute('data-nonce') || '');
            panel.querySelectorAll('input[name], select[name]').forEach(function(el) {
                if (el.type === 'checkbox') {
                    if (el.checked) fd.append(el.name, el.value);
                } else {
                    fd.append(el.name, el.value);
                }
            });
            return fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    if (res && res.success) { say(l10n.adv_saved || 'Saved', false); return; }
                    say(l10n.adv_failed || 'Could not save. Try again.', true);
                })
                .catch(function() { say(l10n.adv_failed || 'Could not save. Try again.', true); });
        }

        toggle.addEventListener('change', function() { showFields(); save(); });
        panel.querySelectorAll('select, input[type="checkbox"]').forEach(function(el) {
            if (el !== toggle) el.addEventListener('change', save);
        });
        var msg = document.getElementById('simproba_guest_message');
        if (msg) msg.addEventListener('change', save);
        showFields();
    })();

    const form = document.getElementById('mainform');
    const saveButton = form ? form.querySelector('.woocommerce-save-button') : null;
    const roleSelector = document.getElementById('simproba_role_selector');
    const urlRole = (typeof simprobaAdmin !== 'undefined' && simprobaAdmin.selectRole)
        ? simprobaAdmin.selectRole
        : (new URLSearchParams(window.location.search).get('simproba_role') || '');
    if (roleSelector && urlRole && roleSelector.querySelector('option[value="' + urlRole + '"]')) {
        roleSelector.value = urlRole;
    }
    const applyToSelector = document.getElementById('simproba_apply_to');
    const categorySelectorContainer = document.getElementById('simproba_category_selector_container');
    const enableContainer = document.getElementById('simproba_enable_container');
    const discountFieldsContainer = document.getElementById('simproba_discount_fields_container');
    const categoriesBlock = document.getElementById('simproba-block-categories');
    const unsavedNotice = document.getElementById('simproba-unsaved-notice');

    const REQUIRED_BLOCK_IDS = [
        'simproba-block-categories',
        'simproba-block-planning',
        'simproba-block-individual',
        'simproba-block-advanced',
        'simproba-block-overview',
        'simproba-block-ai',
        'simproba-block-layout',
    ];

    let currentEditingRole = roleSelector.value;
    let roleSnapshot = '';
    let isDirty = false;
    let isRevertingRole = false;

    // Éléments Planning
    const planningWrapper = document.getElementById('simproba_planning_container');
    const planningContent = document.getElementById('simproba_planning_content');
    const toggleHeader = document.getElementById('simproba_planning_toggle');
    const inputDateStart = document.getElementById('simproba_display_date_start');
    const inputDateEnd = document.getElementById('simproba_display_date_end');

    if (!form || !saveButton || !roleSelector || !applyToSelector || !enableContainer) {
        console.error('Simple Role Based Pricing: Éléments critiques manquants');
        return;
    }

    if (!discountFieldsContainer) {
        console.warn('Simple Role Based Pricing: bloc catégories absent — ordre des blocs corrompu, rechargement conseillé.');
    }

    function getRuleStatus(data) {
        if (data.enable !== 'yes') {
            return { key: 'inactive', label: srbpL10n.status_inactive };
        }
        const start = data.date_start || data.global?.date_start || '';
        const end   = data.date_end || data.global?.date_end || '';
        if (!start && !end) {
            return { key: 'active', label: srbpL10n.status_active };
        }
        const now = Date.now();
        const startTs = start ? new Date(start.replace(' ', 'T')).getTime() : 0;
        const endTs   = end   ? new Date(end.replace(' ', 'T')).getTime()   : Infinity;
        if (start && now < startTs) return { key: 'scheduled', label: srbpL10n.status_scheduled };
        if (end && now > endTs)     return { key: 'expired',   label: srbpL10n.status_expired };
        return { key: 'active', label: srbpL10n.status_active };
    }

    function updateRuleStatusBadge(data) {
        const el = document.getElementById('simproba_rule_status');
        if (!el) return;
        const st = getRuleStatus(data);
        el.textContent = st.label;
        el.className = 'simproba-rule-status simproba-rule-status--' + st.key;
    }

    function setUnsavedState(dirty) {
        isDirty = dirty;
        if (unsavedNotice) {
            unsavedNotice.hidden = !dirty;
            unsavedNotice.textContent = dirty ? srbpL10n.unsaved_notice : '';
        }
    }

    function captureRoleSnapshot(role) {
        currentEditingRole = role;
        const input = document.querySelector(`input[name="simproba_rules_${role}"]`);
        roleSnapshot = input ? input.value : '';
        setUnsavedState(false);
    }

    function handleRoleChange(newRole) {
        if (isRevertingRole || newRole === currentEditingRole) return;
        if (isDirty && !window.confirm(srbpL10n.unsaved_confirm)) {
            isRevertingRole = true;
            roleSelector.value = currentEditingRole;
            if (typeof jQuery !== 'undefined') {
                jQuery(roleSelector).val(currentEditingRole).trigger('change.select2');
            }
            isRevertingRole = false;
            return;
        }
        renderRoleFields(newRole);
    }

    function getApplyToLabel() {
        return applyToSelector.options[applyToSelector.selectedIndex]
            ? applyToSelector.options[applyToSelector.selectedIndex].text
            : '';
    }

    function updateApplyToBlockUI() {
        const isCategories = applyToSelector.value === 'categories';
        const label = getApplyToLabel();

        if (categoriesBlock) {
            const titleEl = categoriesBlock.querySelector('.simproba-block-title');
            if (titleEl) titleEl.textContent = label;
        }

        const panelItem = document.querySelector('.simproba-panel-nav-item[data-target="simproba-block-categories"]');
        const panelLabel = panelItem ? panelItem.querySelector('.simproba-panel-nav-label') : null;
        if (panelLabel) panelLabel.textContent = label;

        if (discountFieldsContainer) {
            discountFieldsContainer.style.display = 'block';
        }
        if (categorySelectorContainer) {
            categorySelectorContainer.style.display = isCategories ? 'flex' : 'none';
        }
        const defaultHint = document.getElementById('simproba_default_discount_hint');
        if (defaultHint) {
            defaultHint.hidden = !isCategories;
        }
    }

    const availableCategories = document.getElementById('available-categories')?.querySelector('ul');
    const selectedCategories = document.getElementById('selected-categories')?.querySelector('ul');

    function createCategoryRow(id, name, type, val, role) {
    const li = document.createElement('li');
    li.className = 'simproba-cat-row';
    li.dataset.category = id;

    // Nodes are built with textContent / properties (no innerHTML): names and values come from stored data.
    const nameEl = document.createElement('span');
    nameEl.className = 'cat-name';
    nameEl.textContent = name;

    const typeEl = document.createElement('select');
    typeEl.className = 'cat-type';
    [
        ['global', srbpL10n.global],
        ['fixed', srbpL10n.fixed],
        ['percentage', srbpL10n.percentage],
        ['fixed_price', srbpL10n.fixed_price]
    ].forEach(function(opt) {
        const optionEl = document.createElement('option');
        optionEl.value = opt[0];
        optionEl.textContent = opt[1];
        if (type === opt[0]) {
            optionEl.selected = true;
        }
        typeEl.appendChild(optionEl);
    });

    const valueEl = document.createElement('input');
    valueEl.type = 'number';
    valueEl.className = 'cat-discount-input';
    valueEl.step = '0.01';
    valueEl.value = (val !== undefined && val !== null && isFinite(Number(val))) ? String(Number(val)) : '';

    li.appendChild(nameEl);
    li.appendChild(typeEl);
    li.appendChild(valueEl);

    li.querySelectorAll('input, select').forEach(el => {
        el.addEventListener('change', () => {
            if (el.classList.contains('cat-type')) {
                const valInput = li.querySelector('.cat-discount-input');
                const isGlobal = el.value === 'global';
                if (valInput) {
                    valInput.disabled = isGlobal;
                    if (isGlobal) valInput.value = 0;
                }
            }
            updateSettings(role);
        });
    });
    const typeSelect = li.querySelector('.cat-type');
    const valInput = li.querySelector('.cat-discount-input');
    if (typeSelect?.value === 'global' && valInput) {
        valInput.disabled = true;
    }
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

        // Same markup as before, but built from nodes so no stored value is ever parsed as HTML.
        function makeEl(tag, className, text) {
            const el = document.createElement(tag);
            if (className) el.className = className;
            if (text !== undefined) el.textContent = text;
            return el;
        }

        enableContainer.textContent = '';
        const enableRow = makeEl('div', 'simproba-enable-row');
        const enableLabel = makeEl('label', 'simproba-enable-field');
        enableLabel.appendChild(makeEl('span', 'simproba-enable-label', srbpL10n.enable));
        const toggleSwitch = makeEl('span', 'toggle-switch');
        const enableInput = document.createElement('input');
        enableInput.type = 'checkbox';
        enableInput.id = 'simproba_enable_' + role;
        enableInput.checked = (settings.enable === 'yes');
        toggleSwitch.appendChild(enableInput);
        toggleSwitch.appendChild(makeEl('span', 'slider'));
        enableLabel.appendChild(toggleSwitch);
        enableRow.appendChild(enableLabel);
        const ruleStatus = makeEl('span', 'simproba-rule-status simproba-rule-status--inactive');
        ruleStatus.id = 'simproba_rule_status';
        enableRow.appendChild(ruleStatus);
        enableContainer.appendChild(enableRow);

        if (discountFieldsContainer) {
            discountFieldsContainer.textContent = '';

            const typeField = makeEl('div', 'simproba-role-field');
            const typeLabel = document.createElement('label');
            typeLabel.appendChild(makeEl('span', 'title', srbpL10n.discount_type));
            const typeSelect = document.createElement('select');
            typeSelect.id = 'simproba_discount_type_' + role;
            [
                ['fixed', srbpL10n.fixed],
                ['percentage', srbpL10n.percentage],
                ['fixed_price', srbpL10n.fixed_price]
            ].forEach(function(opt) {
                const optionEl = makeEl('option', '', opt[1]);
                optionEl.value = opt[0];
                if (currentType === opt[0]) optionEl.selected = true;
                typeSelect.appendChild(optionEl);
            });
            typeLabel.appendChild(typeSelect);
            typeField.appendChild(typeLabel);
            discountFieldsContainer.appendChild(typeField);

            const valueField = makeEl('div', 'simproba-role-field');
            const valueLabel = document.createElement('label');
            valueLabel.appendChild(makeEl('span', 'title', srbpL10n.discount_value));
            const valueInput = document.createElement('input');
            valueInput.type = 'number';
            valueInput.id = 'simproba_discount_value_' + role;
            valueInput.step = '0.01';
            valueInput.value = (currentVal !== undefined && currentVal !== null && isFinite(Number(currentVal))) ? String(Number(currentVal)) : '';
            valueLabel.appendChild(valueInput);
            valueField.appendChild(valueLabel);
            discountFieldsContainer.appendChild(valueField);
        }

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

        const enableEl = document.getElementById(`simproba_enable_${role}`);
        if (enableEl) enableEl.addEventListener('change', () => updateSettings(role));
        const typeEl = document.getElementById(`simproba_discount_type_${role}`);
        if (typeEl) typeEl.addEventListener('change', () => updateSettings(role));
        const valueEl = document.getElementById(`simproba_discount_value_${role}`);
        if (valueEl) valueEl.addEventListener('input', () => updateSettings(role));

        const applyToHidden = document.querySelector(`input[name="simproba_apply_to_${role}"]`);
        const savedApplyTo = settings.apply_to
            || applyToHidden?.value
            || (settings.categories && Object.keys(settings.categories).length ? 'categories' : 'all');
        if (applyToSelector.value !== savedApplyTo) {
            applyToSelector.value = savedApplyTo;
            if (typeof jQuery !== 'undefined' && jQuery(applyToSelector).hasClass('select2-hidden-accessible')) {
                jQuery(applyToSelector).val(savedApplyTo).trigger('change.select2');
            }
        }

        updateApplyToBlockUI();
        syncPanelInfo();
        updateSettings(role);
        captureRoleSnapshot(role);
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
            discount_type: document.getElementById(`simproba_discount_type_${role}`)?.value
                || document.querySelector(`input[name="simproba_discount_type_${role}"]`)?.value
                || 'percentage',
            discount_value: document.getElementById(`simproba_discount_value_${role}`)?.value
                ?? document.querySelector(`input[name="simproba_discount_value_${role}"]`)?.value
                ?? 0,
            apply_to: applyToSelector.value,
            date_start: inputDateStart?.value || '',
            date_end: inputDateEnd?.value || '',
            categories: categoryData
        };

        let rulesInput = document.querySelector(`input[name="simproba_rules_${role}"]`);
        if (rulesInput) {
            rulesInput.value = JSON.stringify(data);
            setUnsavedState(rulesInput.value !== roleSnapshot);
        }

        updateRuleStatusBadge(data);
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
        function handleCategoryListClick(e) {
            if (e.target.closest('select, input, button')) return;
            const li = e.target.closest('li[data-category]');
            if (li) li.classList.toggle('selected');
        }
        [availableCategories, selectedCategories].forEach(list => {
            list.addEventListener('click', handleCategoryListClick);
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
    updateApplyToBlockUI();
    syncPanelInfo();
    updateSettings(role);
});
    [inputDateStart, inputDateEnd].forEach(el => el?.addEventListener('change', () => updateSettings(roleSelector.value)));

    if (typeof jQuery !== 'undefined') {
        jQuery(roleSelector).on('change', function() {
            if (!isRevertingRole) handleRoleChange(this.value);
        });
    } else {
        roleSelector.addEventListener('change', () => handleRoleChange(roleSelector.value));
    }

    form.addEventListener('submit', () => {
        updateSettings(roleSelector.value);
        captureRoleSnapshot(roleSelector.value);
    });

    window.addEventListener('beforeunload', function(e) {
        if (window.simprobaSkipUnload) {
            return;
        }
        if (isDirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Init
    if (roleSelector.value) renderRoleFields(roleSelector.value);

    initAiGenerator();

    /* ================================================
       WORKSPACE — ordre unique + Plan canvas (vue fractale)
    ================================================ */
    const panelList       = document.getElementById('simproba-panel-list');
    const planCanvas      = document.getElementById('simproba-plan-canvas');
    const planCatSlot     = document.getElementById('simproba-plan-cat-slot');
    const planCatGhost    = document.getElementById('simproba-plan-cat-ghost');
    const planStackBody   = document.getElementById('simproba-plan-stack-body');
    const PINNED_BLOCK_ID = 'simproba-block-categories';

    if (!planCanvas || !planStackBody) return;

    const planBlockLabels = (function() {
        try {
            return JSON.parse(planCanvas.dataset.blockLabels || '{}');
        } catch (e) {
            return {};
        }
    })();
    const planBlockSizes = (function() {
        try {
            return JSON.parse(planCanvas.dataset.blockSizes || '{}');
        } catch (e) {
            return {};
        }
    })();

    const simprobaCfg = (typeof simprobaAdmin !== 'undefined') ? simprobaAdmin : {};
    const layoutNonce = simprobaCfg.nonce || (typeof simprobaNonce !== 'undefined' ? simprobaNonce : '');

    let blockOrder = normalizeBlockOrder(
        (simprobaCfg.savedOrder && simprobaCfg.savedOrder.length)
            ? simprobaCfg.savedOrder.filter(function(id) { return id !== 'simproba-block-config'; })
            : (typeof simprobaSavedOrder !== 'undefined' && simprobaSavedOrder.length)
                ? simprobaSavedOrder.filter(function(id) { return id !== 'simproba-block-config'; })
                : REQUIRED_BLOCK_IDS.slice()
    );

    let dragSrcBlock = null;
    let dragPlanChip = null;
    let planCanvasBound = false;
    /** Colonne produits du haut : uniquement si déposé explicitement sur le slot (data-categories-pinned). */
    let categoriesPinned = planCanvas.dataset.categoriesPinned === '1';
    if (planCanvas.dataset.categoriesPinned === undefined && simprobaCfg.categoriesPinned) {
        categoriesPinned = true;
    }

    function normalizeBlockOrder(order) {
        const result = (order || []).filter(function(id) {
            return REQUIRED_BLOCK_IDS.indexOf(id) !== -1;
        });
        REQUIRED_BLOCK_IDS.forEach(function(id) {
            if (result.indexOf(id) === -1) result.push(id);
        });
        return result;
    }

    function getBlockStack() {
        return document.getElementById('simproba-block-stack');
    }

    function getStackBlockIds() {
        if (categoriesPinned) {
            return blockOrder.filter(function(id) {
                return id !== PINNED_BLOCK_ID;
            });
        }
        return blockOrder.slice();
    }

    function categoriesInPlanColumn() {
        return !!(planCatSlot && planCatSlot.querySelector(
            '.simproba-plan-chip[data-target="' + PINNED_BLOCK_ID + '"]'
        ));
    }

    function readLayoutFromCanvas() {
        const stackIds = Array.from(planStackBody.querySelectorAll('.simproba-plan-chip')).map(function(c) {
            return c.dataset.target;
        });
        const pinned = categoriesInPlanColumn();
        if (pinned) {
            const stackOnly = stackIds.filter(function(id) {
                return id !== PINNED_BLOCK_ID;
            });
            return {
                order: normalizeBlockOrder([PINNED_BLOCK_ID].concat(stackOnly)),
                pinned: true
            };
        }
        return {
            order: normalizeBlockOrder(stackIds),
            pinned: false
        };
    }

    function syncCategoriesPinnedState(pinned) {
        categoriesPinned = !!pinned;
        if (planCanvas) {
            planCanvas.dataset.categoriesPinned = categoriesPinned ? '1' : '0';
        }
    }

    function commitLayoutFromCanvas(persist) {
        const layout = readLayoutFromCanvas();
        const orderChanged = JSON.stringify(layout.order) !== JSON.stringify(blockOrder);
        const pinChanged = categoriesPinned !== layout.pinned;
        if (orderChanged || pinChanged) {
            setBlockOrder(layout.order, persist, layout.pinned);
        } else {
            syncCategoriesPinnedState(layout.pinned);
            renderPlanCanvas();
        }
    }

    function categoriesInTopColumn() {
        const col2 = document.querySelector('.simproba-top-col--categories');
        const cat = document.getElementById(PINNED_BLOCK_ID);
        return !!(col2 && cat && col2.contains(cat));
    }

    function shouldPinCategories() {
        return categoriesPinned;
    }

    function readOrderFromStackDom() {
        const stack = getBlockStack();
        if (!stack) return blockOrder.slice();
        const stackIds = Array.from(stack.querySelectorAll(':scope > .simproba-block')).map(function(b) {
            return b.id;
        });
        if (!categoriesPinned) {
            return normalizeBlockOrder(stackIds);
        }
        let si = 0;
        return normalizeBlockOrder(blockOrder.map(function(id) {
            if (id === PINNED_BLOCK_ID) return id;
            return stackIds[si++] || id;
        }));
    }

    function saveOrder() {
        const xhr = new XMLHttpRequest();
        const pinnedVal = categoriesPinned ? '1' : '0';
        xhr.open('POST', ajaxurl);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 300 && planCanvas) {
                planCanvas.dataset.categoriesPinned = pinnedVal;
            }
        };
        xhr.send(
            'action=simproba_save_blocks_order' +
            '&nonce=' + encodeURIComponent(layoutNonce) +
            '&order=' + encodeURIComponent(JSON.stringify(blockOrder)) +
            '&pinned=' + pinnedVal
        );
    }

    function applyBlockOrder() {
        const col2 = document.querySelector('.simproba-top-col--categories');
        const stack = getBlockStack();
        const pinCat = shouldPinCategories();

        blockOrder.forEach(function(id) {
            const block = document.getElementById(id);
            if (!block) return;
            if (id === PINNED_BLOCK_ID) {
                if (pinCat && col2) {
                    col2.appendChild(block);
                } else if (stack) {
                    stack.appendChild(block);
                }
            } else if (stack) {
                stack.appendChild(block);
            }
        });

        if (col2) {
            col2.classList.toggle('simproba-col-empty', col2.childElementCount === 0);
        }

        syncPanelState();
    }

    function fractalMarkupForBlock(id) {
        const key = id.replace('simproba-block-', '');
        if (id === 'simproba-block-overview') {
            let cells = '';
            for (let i = 0; i < 18; i++) cells += '<span class="cell"></span>';
            return '<span class="simproba-plan-chip-fractal simproba-plan-chip-fractal--overview" aria-hidden="true">' + cells + '</span>';
        }
        if (id === 'simproba-block-categories') {
            return (
                '<span class="simproba-plan-chip-fractal simproba-plan-chip-fractal--categories" aria-hidden="true">' +
                '<span class="col"><span class="line"></span><span class="line"></span><span class="line line-short"></span></span>' +
                '<span class="col"><span class="line"></span><span class="line"></span><span class="line line-short"></span></span>' +
                '</span>'
            );
        }
        if (id === 'simproba-block-planning') {
            return (
                '<span class="simproba-plan-chip-fractal simproba-plan-chip-fractal--planning" aria-hidden="true">' +
                '<span class="line"></span><span class="line line-short"></span>' +
                '</span>'
            );
        }
        return (
            '<span class="simproba-plan-chip-fractal simproba-plan-chip-fractal--' + key + '" aria-hidden="true">' +
            '<span class="line"></span></span>'
        );
    }

    function createPlanChip(id) {
        const chip = document.createElement('div');
        const size = planBlockSizes[id] || 'm';
        chip.className = 'simproba-plan-chip';
        chip.dataset.target = id;
        chip.dataset.size = size;
        chip.setAttribute('draggable', 'true');
        chip.setAttribute('role', 'button');
        chip.setAttribute('tabindex', '0');
        chip.setAttribute('title', planBlockLabels[id] || id);

        const label = document.createElement('span');
        label.className = 'simproba-plan-chip-label';
        label.textContent = planBlockLabels[id] || id;

        const body = document.createElement('div');
        body.className = 'simproba-plan-chip-preview';
        body.innerHTML = fractalMarkupForBlock(id);
        const bar = document.createElement('span');
        bar.className = 'simproba-plan-chip-bar';
        body.appendChild(bar);

        chip.appendChild(label);
        chip.appendChild(body);
        return chip;
    }

    function createDropSlot(zone, index) {
        const slot = document.createElement('div');
        slot.className = 'simproba-plan-drop-slot';
        slot.dataset.zone = zone;
        slot.dataset.insertIndex = String(index);
        slot.setAttribute('aria-label', 'Drop zone');
        return slot;
    }

    function updatePlanChipStates() {
        planCanvas.querySelectorAll('.simproba-plan-chip').forEach(function(chip) {
            const block = document.getElementById(chip.dataset.target);
            if (!block) return;
            const collapsed = block.classList.contains('is-collapsed');
            chip.classList.toggle('is-collapsed-preview', collapsed);
            chip.classList.toggle('is-active', chip.classList.contains('is-active'));
            const bar = chip.querySelector('.simproba-plan-chip-bar');
            if (bar) bar.style.width = collapsed ? '35%' : '100%';
        });
    }

    function renderPlanCanvas() {
        const stackIds = getStackBlockIds();

        planCatSlot.innerHTML = '';
        planStackBody.innerHTML = '';

        if (planCatGhost) {
            planCatGhost.classList.toggle('is-visible', !categoriesPinned);
            if (!categoriesPinned) {
                planCatSlot.appendChild(planCatGhost);
            }
        }

        if (categoriesPinned) {
            planCatSlot.appendChild(createPlanChip(PINNED_BLOCK_ID));
        }

        stackIds.forEach(function(id, index) {
            planStackBody.appendChild(createDropSlot('stack', index));
            planStackBody.appendChild(createPlanChip(id));
        });
        planStackBody.appendChild(createDropSlot('stack', stackIds.length));

        updatePlanChipStates();
    }

    function scrollToBlock(blockId, navItem) {
        const block = document.getElementById(blockId);
        if (!block) return;
        block.classList.remove('is-collapsed');
        block.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (navItem) {
            panelList.querySelectorAll('.simproba-panel-nav-item').forEach(function(n) {
                n.classList.remove('is-active');
            });
            navItem.classList.add('is-active');
        }
        planCanvas.querySelectorAll('.simproba-plan-chip').forEach(function(c) {
            c.classList.remove('is-active');
        });
        const chip = planCanvas.querySelector('.simproba-plan-chip[data-target="' + blockId + '"]');
        if (chip) {
            chip.classList.add('is-active');
            updatePlanChipStates();
        }
    }

    function renderContextNav() {
        if (!panelList) return;
        let nav = document.getElementById('simproba-panel-block-nav');
        if (!nav) {
            const divider = document.createElement('li');
            divider.className = 'simproba-panel-divider';
            divider.setAttribute('aria-hidden', 'true');
            panelList.appendChild(divider);
            nav = document.createElement('ul');
            nav.id = 'simproba-panel-block-nav';
            nav.className = 'simproba-panel-block-nav';
            nav.setAttribute('aria-label', 'Block navigation');
            panelList.appendChild(nav);
        }
        nav.innerHTML = '';
        blockOrder.forEach(function(id) {
            const li = document.createElement('li');
            li.className = 'simproba-panel-nav-item';
            li.dataset.target = id;
            li.setAttribute('role', 'button');
            li.setAttribute('tabindex', '0');
            const dot = document.createElement('span');
            dot.className = 'simproba-panel-nav-dot';
            dot.setAttribute('aria-hidden', 'true');
            const label = document.createElement('span');
            label.className = 'simproba-panel-nav-label';
            label.textContent = planBlockLabels[id] || id;
            li.appendChild(dot);
            li.appendChild(label);
            li.addEventListener('click', function() {
                scrollToBlock(id, li);
            });
            li.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    scrollToBlock(id, li);
                }
            });
            nav.appendChild(li);
        });
    }

    function syncPanelState() {
        renderPlanCanvas();
        renderContextNav();
    }

    function insertChipAtStackIndex(chip, index) {
        const slots = Array.from(planStackBody.querySelectorAll('.simproba-plan-drop-slot'));
        const slot = slots[index];
        if (slot) {
            slot.after(chip);
        } else {
            planStackBody.appendChild(chip);
        }
    }

    function moveChipToCategoriesZone(chip) {
        if (chip.dataset.target !== PINNED_BLOCK_ID) return;
        planCatSlot.innerHTML = '';
        planCatSlot.appendChild(chip);
        if (planCatGhost) planCatGhost.classList.remove('is-visible');
    }

    function bindPlanCanvas() {
        if (planCanvasBound) return;
        planCanvasBound = true;

        planCanvas.addEventListener('click', function(e) {
            const chip = e.target.closest('.simproba-plan-chip');
            if (!chip) return;
            const navItem = panelList && panelList.querySelector(
                '.simproba-panel-nav-item[data-target="' + chip.dataset.target + '"]'
            );
            scrollToBlock(chip.dataset.target, navItem);
        });

        planCanvas.addEventListener('dragstart', function(e) {
            const chip = e.target.closest('.simproba-plan-chip');
            if (!chip) return;
            dragPlanChip = chip;
            setTimeout(function() { chip.classList.add('is-dragging-chip'); }, 0);
            e.dataTransfer.effectAllowed = 'move';
            planCanvas.classList.add('is-plan-dragging');
        });

        planCanvas.addEventListener('dragend', function() {
            planCanvas.querySelectorAll('.simproba-plan-drop-slot, .simproba-plan-zone').forEach(function(el) {
                el.classList.remove('is-drop-target', 'is-drop-hover');
            });
            planCanvas.querySelectorAll('.simproba-plan-chip').forEach(function(c) {
                c.classList.remove('is-dragging-chip');
            });
            planCanvas.classList.remove('is-plan-dragging');
            if (dragPlanChip) {
                commitLayoutFromCanvas(true);
            }
            dragPlanChip = null;
        });

        planCanvas.addEventListener('dragover', function(e) {
            if (!dragPlanChip) return;
            const slot = e.target.closest('.simproba-plan-drop-slot');
            const catBody = e.target.closest(
                '#simproba-plan-cat-slot, .simproba-plan-zone--categories, .simproba-plan-slot-empty'
            );
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';

            planCanvas.querySelectorAll('.simproba-plan-drop-slot, .simproba-plan-zone--categories').forEach(function(el) {
                el.classList.remove('is-drop-hover');
            });

            if (slot) {
                slot.classList.add('is-drop-hover');
                const chips = Array.from(planStackBody.querySelectorAll('.simproba-plan-chip'));
                const slots = Array.from(planStackBody.querySelectorAll('.simproba-plan-drop-slot'));
                const idx = slots.indexOf(slot);
                if (idx > -1) {
                    const ref = chips[idx] || null;
                    if (ref && dragPlanChip !== ref) {
                        planStackBody.insertBefore(dragPlanChip, ref);
                    } else if (!ref) {
                        planStackBody.appendChild(dragPlanChip);
                    }
                }
            } else if (catBody && dragPlanChip.dataset.target === PINNED_BLOCK_ID) {
                e.target.closest('.simproba-plan-zone--categories').classList.add('is-drop-hover');
                moveChipToCategoriesZone(dragPlanChip);
            }
        });

        planCanvas.addEventListener('dragleave', function(e) {
            const slot = e.target.closest('.simproba-plan-drop-slot');
            if (slot) slot.classList.remove('is-drop-hover');
        });

        planCanvas.addEventListener('drop', function(e) {
            e.preventDefault();
            if (!dragPlanChip) return;

            const slot = e.target.closest('.simproba-plan-drop-slot');
            const catZone = e.target.closest(
                '.simproba-plan-zone--categories, #simproba-plan-cat-slot, .simproba-plan-slot-empty'
            );

            if (slot && slot.parentElement === planStackBody) {
                const slots = Array.from(planStackBody.querySelectorAll('.simproba-plan-drop-slot'));
                const idx = slots.indexOf(slot);
                insertChipAtStackIndex(dragPlanChip, idx);
            } else if (catZone && dragPlanChip.dataset.target === PINNED_BLOCK_ID) {
                moveChipToCategoriesZone(dragPlanChip);
            } else if (catZone) {
                renderPlanCanvas();
            }

            planCanvas.querySelectorAll('.is-drop-hover').forEach(function(el) {
                el.classList.remove('is-drop-hover');
            });

            commitLayoutFromCanvas(true);
            dragPlanChip = null;
        });
    }

    function setBlockOrder(newOrder, persist, pinned) {
        if (typeof pinned === 'boolean') {
            syncCategoriesPinnedState(pinned);
        }
        blockOrder = normalizeBlockOrder(newOrder);
        applyBlockOrder();
        if (persist !== false) saveOrder();
    }

    function bindCollapse(block) {
        const btn = block.querySelector('.simproba-collapse-btn');
        if (!btn) return;
        btn.addEventListener('click', function() {
            block.classList.toggle('is-collapsed');
            syncPanelState();
        });
    }

    function bindBlockDrag(block) {
        block.setAttribute('draggable', 'true');
        block.addEventListener('dragstart', function(e) {
            if (e.target.closest && e.target.closest('#simproba-plan-canvas, .simproba-plan-chip, .simproba-plan-map-wrap')) {
                return;
            }
            if (block.id === PINNED_BLOCK_ID && categoriesInTopColumn()) {
                e.preventDefault();
                return;
            }
            dragSrcBlock = block;
            setTimeout(function() { block.classList.add('is-dragging'); }, 0);
            e.dataTransfer.effectAllowed = 'move';
        });
        block.addEventListener('dragend', function() {
            block.classList.remove('is-dragging');
            if (dragSrcBlock !== block) {
                return;
            }
            const stack = getBlockStack();
            if (stack) {
                stack.querySelectorAll('.simproba-block').forEach(function(b) {
                    b.classList.remove('drag-over');
                });
            }
            setBlockOrder(readOrderFromStackDom(), true, categoriesInTopColumn());
            dragSrcBlock = null;
        });
        block.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            if (dragSrcBlock && dragSrcBlock !== block) {
                const stack = getBlockStack();
                if (stack) {
                    stack.querySelectorAll('.simproba-block').forEach(function(b) {
                        b.classList.remove('drag-over');
                    });
                }
                block.classList.add('drag-over');
            }
        });
        block.addEventListener('dragleave', function() {
            block.classList.remove('drag-over');
        });
        block.addEventListener('drop', function(e) {
            e.preventDefault();
            block.classList.remove('drag-over');
            if (!dragSrcBlock || dragSrcBlock === block) return;
            const stack = getBlockStack();
            if (!stack) return;
            const all = Array.from(stack.querySelectorAll(':scope > .simproba-block'));
            if (all.indexOf(dragSrcBlock) < all.indexOf(block)) {
                block.after(dragSrcBlock);
            } else {
                block.before(dragSrcBlock);
            }
            dragSrcBlock = null;
            setBlockOrder(readOrderFromStackDom());
        });
    }

    REQUIRED_BLOCK_IDS.forEach(function(blockId) {
        const block = document.getElementById(blockId);
        if (!block) return;
        bindCollapse(block);
        bindBlockDrag(block);
    });

    bindPlanCanvas();
    renderPlanCanvas();
    renderContextNav();
    updateApplyToBlockUI();

    window.simprobaApplyBlockLayout = function() {
        applyBlockOrder();
    };

    const hasSavedLayout = (simprobaCfg.savedOrder && simprobaCfg.savedOrder.length) ||
        (typeof simprobaSavedOrder !== 'undefined' && simprobaSavedOrder.length);
    if (!hasSavedLayout && REQUIRED_BLOCK_IDS.length > 0) {
        saveOrder();
    }
});

function initAiGenerator() {
    const btn = document.getElementById('simproba-ai-generate');
    const promptEl = document.getElementById('simproba-ai-prompt');
    const list = document.getElementById('simproba-health');
    const statusEl = document.getElementById('simproba-ai-status');
    if (!btn || !promptEl || !list) {
        return;
    }

    const l10n = (typeof srbpL10n !== 'undefined') ? srbpL10n : {};
    const cfg = (typeof simprobaAdmin !== 'undefined') ? simprobaAdmin : {};
    const ajax = (typeof ajaxurl !== 'undefined') ? ajaxurl : '';

    function showStatus(msg) {
        if (!statusEl) {
            return;
        }
        statusEl.className = 'notice notice-error inline';
        statusEl.innerHTML = '<p></p>';
        statusEl.querySelector('p').textContent = msg;
        statusEl.hidden = false;
    }

    function hideStatus() {
        if (!statusEl) {
            return;
        }
        statusEl.hidden = true;
        statusEl.textContent = '';
    }

    function setState(row, state, label, detail) {
        const stateEl = row.querySelector('.simproba-health-state');
        const detailEl = row.querySelector('.simproba-health-detail');
        if (stateEl) {
            stateEl.className = 'simproba-health-state simproba-state-' + state;
            stateEl.textContent = label;
        }
        if (detailEl) {
            detailEl.textContent = detail || '';
        }
    }

    function runCheck(check, extra) {
        const fd = new FormData();
        fd.append('action', 'simproba_ai_run_check');
        fd.append('check', check);
        fd.append('nonce', cfg.aiNonce || '');
        if (extra) {
            Object.keys(extra).forEach(function(key) {
                if (extra[key] !== undefined && extra[key] !== null) {
                    fd.append(key, extra[key]);
                }
            });
        }
        return fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res && res.success && res.data && res.data.status) {
                    return res.data;
                }
                const message = res && res.data && res.data.message
                    ? res.data.message
                    : (l10n.ai_server_error || 'The request failed. Try again.');
                return { status: 'fail', detail: message };
            })
            .catch(function(err) {
                return {
                    status: 'fail',
                    detail: (l10n.ai_server_error || 'The request failed. Try again.') + (err && err.message ? ' — ' + err.message : ''),
                };
            });
    }

    promptEl.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            btn.click();
        }
    });

    btn.addEventListener('click', function() {
        const prompt = promptEl.value.trim();
        if (!prompt) {
            promptEl.focus();
            showStatus(l10n.ai_empty_prompt || 'Describe the role discount first.');
            return;
        }

        const roleEl = document.getElementById('simproba_role_selector');
        const currentRole = roleEl ? roleEl.value : '';
        const labels = {
            ok: l10n.ai_ok || 'OK',
            fail: l10n.ai_fail || 'Failed',
            skip: l10n.ai_skipped || 'Skipped',
        };

        hideStatus();
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        list.hidden = false;

        const rows = Array.prototype.slice.call(list.querySelectorAll('li[data-check]'));
        rows.forEach(function(row) {
            setState(row, 'pending', '·', '');
        });

        let skipRest = false;
        let parsedPayload = null;
        let savedRole = '';

        function next(index) {
            if (index >= rows.length) {
                btn.disabled = false;
                btn.removeAttribute('aria-busy');
                if (savedRole) {
                    window.simprobaSkipUnload = true;
                    const url = new URL(window.location.href);
                    url.searchParams.set('simproba_ai_saved', '1');
                    url.searchParams.set('simproba_role', savedRole);
                    window.location.assign(url.toString());
                }
                return;
            }

            const row = rows[index];
            const check = row.getAttribute('data-check');

            if (skipRest && (check === 'parse' || check === 'save')) {
                setState(row, 'skip', labels.skip, '');
                next(index + 1);
                return;
            }

            // The model's reading is shown to the manager, who confirms before anything is written.
            if (check === 'save' && parsedPayload) {
                const summary = [
                    parsedPayload.role || '',
                    parsedPayload.discount_type || '',
                    String(parsedPayload.discount_value !== undefined ? parsedPayload.discount_value : ''),
                ].filter(Boolean).join(' · ');
                const cats = Array.isArray(parsedPayload.categories) && parsedPayload.categories.length
                    ? '\n' + parsedPayload.categories.join(', ')
                    : '';
                const question = (l10n.ai_confirm || 'Save this rule?') + '\n\n' + summary + cats;
                if (!window.confirm(question)) {
                    setState(row, 'skip', labels.skip, '');
                    next(index + 1);
                    return;
                }
            }

            setState(row, 'loading', l10n.ai_checking || 'Checking…', '');

            const extra = {
                prompt: prompt,
                current_role: currentRole,
            };
            if (check === 'save' && parsedPayload) {
                extra.payload = JSON.stringify(parsedPayload);
            }

            runCheck(check, extra).then(function(result) {
                const state = labels[result.status] ? result.status : 'fail';
                setState(row, state, labels[state], result.detail || '');

                if (check === 'connector' && state === 'fail') {
                    skipRest = true;
                }
                if (check === 'parse') {
                    if (state === 'ok' && result.payload) {
                        parsedPayload = result.payload;
                    } else {
                        skipRest = true;
                    }
                }
                if (check === 'save' && state === 'ok' && result.role) {
                    savedRole = result.role;
                }

                next(index + 1);
            });
        }

        next(0);
    });
}

/* ================================================
   LAYOUT 3 COLONNES — après rendu complet (Select2 inclus)
================================================ */
window.addEventListener('load', function() {
    var wcTable   = document.querySelector('table.form-table');
    var catBlock  = document.getElementById('simproba-block-categories');
    var panel     = document.getElementById('simproba-panel');
    var enableRow = document.getElementById('simproba_enable_container');
    var unsavedNotice = document.getElementById('simproba-unsaved-notice');

    if (!wcTable || !catBlock || !panel) return;

    /* ---- Wrapper principal ---- */
    var wrapper = document.createElement('div');
    wrapper.id = 'simproba-top-row';

    var col1 = document.createElement('div');
    col1.className = 'simproba-top-col simproba-top-col--main';

    var col2 = document.createElement('div');
    col2.className = 'simproba-top-col simproba-top-col--categories';

    var col3 = document.createElement('div');
    col3.className = 'simproba-top-col simproba-top-col--panel';

    /* Redimensionner via l'API Select2 + CSS sur le select natif */
    if (typeof jQuery !== 'undefined') {
        ['#simproba_role_selector', '#simproba_apply_to'].forEach(function(sel) {
            var $el = jQuery(sel);
            if (!$el.length) return;
            $el.css('width', '160px');
            /* Détruire et recréer Select2 à la bonne largeur */
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
                $el.select2({ width: '160px' });
            }
        });
    }

    /* Insérer avant la form-table */
    wcTable.parentNode.insertBefore(wrapper, wcTable);

    col1.appendChild(wcTable);
    if (enableRow) col1.appendChild(enableRow);
    if (unsavedNotice) col1.appendChild(unsavedNotice);

    col3.appendChild(panel);

    wrapper.appendChild(col1);
    wrapper.appendChild(col2);
    wrapper.appendChild(col3);

  /* Stack sous le top-row — ordre appliqué par simprobaApplyBlockLayout */
    var stack = document.getElementById('simproba-block-stack');
    if (stack && wrapper.parentNode && stack.parentNode !== wrapper.parentNode) {
        wrapper.parentNode.insertBefore(stack, wrapper.nextSibling);
    }

    if (typeof window.simprobaApplyBlockLayout === 'function') {
        window.simprobaApplyBlockLayout();
    }

    /* ---- Fix Select2 : écouter l'event select2:select ---- */
    if (typeof jQuery !== 'undefined') {
        jQuery('#simproba_role_selector').on('select2:select', function() {
            var roleVal = document.getElementById('simproba-panel-role-value');
            if (roleVal) roleVal.textContent = jQuery(this).find('option:selected').text();
        });
        jQuery('#simproba_apply_to').on('change select2:select', function() {
            var applyVal = document.getElementById('simproba-panel-applyto-value');
            if (applyVal) applyVal.textContent = jQuery(this).find('option:selected').text();
        });
        /* Init immédiate */
        var roleVal  = document.getElementById('simproba-panel-role-value');
        var applyVal = document.getElementById('simproba-panel-applyto-value');
        if (roleVal)  roleVal.textContent  = jQuery('#simproba_role_selector').find('option:selected').text() || '—';
        if (applyVal) applyVal.textContent = jQuery('#simproba_apply_to').find('option:selected').text()      || '—';
    }
});

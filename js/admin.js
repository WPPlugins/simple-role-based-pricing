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

    const form = document.getElementById('mainform');
    const saveButton = form ? form.querySelector('.woocommerce-save-button') : null;
    const roleSelector = document.getElementById('simproba_role_selector');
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
        'simproba-block-overview',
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

        const panelItem = document.querySelector('.simproba-panel-item[data-target="simproba-block-categories"]');
        const panelLabel = panelItem ? panelItem.querySelector('.simproba-panel-block-label') : null;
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
    li.dataset.category = id;
    li.style.display = 'flex';
    li.style.alignItems = 'center';
    li.style.gap = '10px';
    li.style.marginBottom = '5px';

    li.innerHTML = `
        <span class="cat-name" style="flex:1">${name}</span>
        <select class="cat-type" style="height:28px">
            <option value="global" ${type === 'global' ? 'selected' : ''}>${srbpL10n.global}</option>
            <option value="fixed" ${type === 'fixed' ? 'selected' : ''}>${srbpL10n.fixed}</option>
            <option value="percentage" ${type === 'percentage' ? 'selected' : ''}>${srbpL10n.percentage}</option>
            <option value="fixed_price" ${type === 'fixed_price' ? 'selected' : ''}>${srbpL10n.fixed_price}</option>
        </select>
        <input type="number" class="cat-discount-input" value="${val}" style="width:70px; height:28px;" step="0.01">
    `;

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

        enableContainer.innerHTML = `
            <div class="simproba-enable-row">
                <label class="simproba-enable-field">
                    <span class="simproba-enable-label">${srbpL10n.enable}</span>
                    <span class="toggle-switch">
                        <input type="checkbox" id="simproba_enable_${role}" ${settings.enable === 'yes' ? 'checked' : ''}>
                        <span class="slider"></span>
                    </span>
                </label>
                <span id="simproba_rule_status" class="simproba-rule-status simproba-rule-status--inactive"></span>
            </div>
        `;

        if (discountFieldsContainer) {
            discountFieldsContainer.innerHTML = `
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
        if (isDirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Init
    if (roleSelector.value) renderRoleFields(roleSelector.value);

    /* ================================================
       WORKSPACE — BLOC DRAG & DROP + PANEL SYNC
    ================================================ */
    const blocksContainer = document.getElementById('simproba-blocks');
    const panelList       = document.getElementById('simproba-panel-list');

    if (!blocksContainer || !panelList) return;

    let dragSrcBlock = null;
    let dragSrcPanel = null;

    function getFullBlockOrder() {
        const fromPanel = panelList
            ? Array.from(panelList.querySelectorAll('.simproba-panel-item[data-target]')).map((i) => i.dataset.target)
            : [];
        const fromDom = REQUIRED_BLOCK_IDS.filter((id) => document.getElementById(id));
        const order = [];
        fromPanel.forEach((id) => {
            if (id && !order.includes(id)) order.push(id);
        });
        fromDom.forEach((id) => {
            if (!order.includes(id)) order.push(id);
        });
        REQUIRED_BLOCK_IDS.forEach((id) => {
            if (!order.includes(id)) order.push(id);
        });
        return order;
    }

    function saveOrder() {
        const order = getFullBlockOrder();
        const xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxurl);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.send(
            'action=simproba_save_blocks_order' +
            '&nonce=' + encodeURIComponent(simprobaNonce) +
            '&order=' + encodeURIComponent(JSON.stringify(order))
        );
    }

    function bindCollapse(block) {
        const btn = block.querySelector('.simproba-collapse-btn');
        if (!btn) return;
        btn.addEventListener('click', () => {
            block.classList.toggle('is-collapsed');
            syncPanelState();
        });
    }

    function bindPanelClick(item) {
        item.addEventListener('click', () => {
            const block = document.getElementById(item.dataset.target);
            if (!block) return;
            block.classList.remove('is-collapsed');
            block.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            panelList.querySelectorAll('.simproba-panel-item').forEach(i => i.classList.remove('is-active'));
            item.classList.add('is-active');
            syncPanelState();
        });
    }

    function syncPanelState() {
        const blocks = REQUIRED_BLOCK_IDS.map((id) => document.getElementById(id)).filter(Boolean);

        // Reorder panel items to match blocks order
        blocks.forEach(block => {
            const id   = block.dataset.blockId;
            const item = panelList.querySelector(`.simproba-panel-item[data-target="${id}"]`);
            if (!item) return;
            // If this is the overview block, move the divider just before it first
            if (id === 'simproba-block-overview') {
                const divider = panelList.querySelector('.simproba-panel-divider');
                if (divider) panelList.appendChild(divider);
            }
            panelList.appendChild(item);
        });

        // Update dots
        blocks.forEach(block => {
            const id   = block.dataset.blockId;
            const item = panelList.querySelector(`.simproba-panel-item[data-target="${id}"]`);
            if (!item) return;
            const dot = item.querySelector('.simproba-panel-dot');
            if (!dot) return;
            const collapsed = block.classList.contains('is-collapsed');
            dot.classList.toggle('dot-on',  !collapsed);
            dot.classList.toggle('dot-off',  collapsed);
            item.style.opacity = collapsed ? '0.6' : '1';
        });
    }

    function bindBlockDrag(block) {
        block.setAttribute('draggable', 'true');
        block.addEventListener('dragstart', e => {
            dragSrcBlock = block;
            setTimeout(() => block.classList.add('is-dragging'), 0);
            e.dataTransfer.effectAllowed = 'move';
        });
        block.addEventListener('dragend', () => {
            block.classList.remove('is-dragging');
            blocksContainer.querySelectorAll('.simproba-block').forEach(b => b.classList.remove('drag-over'));
            syncPanelState();
            saveOrder();
        });
        block.addEventListener('dragover', e => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            if (dragSrcBlock && dragSrcBlock !== block) {
                blocksContainer.querySelectorAll('.simproba-block').forEach(b => b.classList.remove('drag-over'));
                block.classList.add('drag-over');
            }
        });
        block.addEventListener('dragleave', () => block.classList.remove('drag-over'));
        block.addEventListener('drop', e => {
            e.preventDefault();
            block.classList.remove('drag-over');
            if (!dragSrcBlock || dragSrcBlock === block) return;
            const all = Array.from(blocksContainer.querySelectorAll('.simproba-block'));
            if (all.indexOf(dragSrcBlock) < all.indexOf(block)) block.after(dragSrcBlock);
            else block.before(dragSrcBlock);
            dragSrcBlock = null;
            syncPanelState();
            saveOrder();
        });
    }

    function bindPanelDrag(item) {
        item.setAttribute('draggable', 'true');
        item.addEventListener('dragstart', () => { dragSrcPanel = item; });
        item.addEventListener('dragend', () => {
            panelList.querySelectorAll('.simproba-panel-item').forEach(i => i.classList.remove('drag-over-panel'));
            dragSrcPanel = null;
        });
        item.addEventListener('dragover', e => {
            e.preventDefault();
            if (dragSrcPanel && dragSrcPanel !== item) {
                panelList.querySelectorAll('.simproba-panel-item').forEach(i => i.classList.remove('drag-over-panel'));
                item.classList.add('drag-over-panel');
            }
        });
        item.addEventListener('dragleave', () => item.classList.remove('drag-over-panel'));
        item.addEventListener('drop', e => {
            e.preventDefault();
            item.classList.remove('drag-over-panel');
            if (!dragSrcPanel || dragSrcPanel === item) return;
            const items = Array.from(panelList.querySelectorAll('.simproba-panel-item'));
            if (items.indexOf(dragSrcPanel) < items.indexOf(item)) item.after(dragSrcPanel);
            else item.before(dragSrcPanel);
            Array.from(panelList.querySelectorAll('.simproba-panel-item')).forEach(pi => {
                const block = document.getElementById(pi.dataset.target);
                if (block) blocksContainer.appendChild(block);
            });
            syncPanelState();
            saveOrder();
        });
    }

    REQUIRED_BLOCK_IDS.forEach((blockId) => {
        const block = document.getElementById(blockId);
        if (!block) return;
        bindCollapse(block);
        bindBlockDrag(block);
    });
    panelList.querySelectorAll('.simproba-panel-item').forEach(item => {
        bindPanelClick(item);
        bindPanelDrag(item);
    });

    if (typeof simprobaSavedOrder !== 'undefined' && simprobaSavedOrder.length) {
        simprobaSavedOrder.filter(function(id) { return id !== 'simproba-block-config'; }).forEach(id => {
            const block = document.getElementById(id);
            if (block) blocksContainer.appendChild(block);
        });
    }

    syncPanelState();

    if (document.getElementById('simproba-block-categories') &&
        panelList.querySelectorAll('.simproba-panel-item[data-target]').length < REQUIRED_BLOCK_IDS.length) {
        saveOrder();
    }
});

/* ================================================
   LAYOUT 3 COLONNES — après rendu complet (Select2 inclus)
================================================ */
window.addEventListener('load', function() {
    var wcTable   = document.querySelector('table.form-table');
    var catBlock  = document.getElementById('simproba-block-categories');
    var panel     = document.getElementById('simproba-panel');
    var enableRow = document.getElementById('simproba_enable_container');
    var unsavedNotice = document.getElementById('simproba-unsaved-notice');
    var planningBlock  = document.getElementById('simproba-block-planning');
    var individualBlock= document.getElementById('simproba-block-individual');

    if (!wcTable || !catBlock || !panel) return;

    /* ---- Wrapper principal ---- */
    var wrapper = document.createElement('div');
    wrapper.id = 'simproba-top-row';
    wrapper.style.cssText = 'display:flex;gap:20px;align-items:flex-start;margin-bottom:20px;';

    /* Col 1 : form-table + config block */
    var col1 = document.createElement('div');
    col1.style.cssText = 'flex:1;min-width:0;overflow:visible;position:relative;z-index:2;';

    /* Col 2 : categories */
    var col2 = document.createElement('div');
    col2.style.cssText = 'flex:1;min-width:0;';

    /* Col 3 : panel */
    var col3 = document.createElement('div');
    col3.style.cssText = 'width:190px;flex-shrink:0;';

    /* ---- Fix largeur th et select2 ---- */
    wcTable.style.width = 'auto';
    wcTable.querySelectorAll('th.titledesc').forEach(function(th) {
        th.style.width = 'auto';
        th.style.paddingRight = '10px';
        th.style.whiteSpace = 'nowrap';
    });
    wcTable.querySelectorAll('td.forminp').forEach(function(td) { td.style.width = 'auto'; });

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

    col2.appendChild(catBlock);
    col3.appendChild(panel);

    wrapper.appendChild(col1);
    wrapper.appendChild(col2);
    wrapper.appendChild(col3);

    /* Planning et Individual en pleine largeur sous le wrapper */
    if (planningBlock)   wrapper.parentNode.insertBefore(planningBlock,   wrapper.nextSibling);
    if (individualBlock) wrapper.parentNode.insertBefore(individualBlock, planningBlock ? planningBlock.nextSibling : wrapper.nextSibling);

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

(function () {
    'use strict';

    const storageKey = 'hrmis:color-theme:v1';
    const presetStorageKey = 'hrmis:color-theme:quick-presets:v1';
    const defaults = {
        navStart: '#2b579a',
        navEnd: '#1e4f8f',
        navText: '#ffffff',
        navActive: '#eef3fb',
        navActiveText: '#2b579a',
        ribbonBg: '#f3f5f8',
        menuBg: '#ffffff',
        menuText: '#1f2937',
        pageBg: '#f6f8fc',
        surface: '#ffffff',
        text: '#172338',
        muted: '#6b778c',
        border: '#d9e0ea',
        primary: '#0d6efd',
        primaryText: '#ffffff',
        secondary: '#6c757d',
        secondaryText: '#ffffff',
        inputBg: '#ffffff',
        inputText: '#1f2937',
        tableHead: '#f3f6fb',
        tableHeadText: '#1f2937',
        modalHeader: '#f8fafc',
        modalHeaderText: '#172338',
        backdrop: '#101827',
        success: '#198754',
        warning: '#d99a00',
        danger: '#dc3545',
        info: '#0b91a8',
        heroStart: '#2b579a',
        heroEnd: '#385a80',
        heroText: '#ffffff',
        kpiEmployees: '#2487f7',
        kpiBranches: '#24b6f1',
        kpiDepartments: '#6c63ff',
        kpiMale: '#3b82f6',
        kpiFemale: '#ec4899',
        active: '#22c55e',
        inactive: '#ef4444'
    };

    const variables = {
        navStart: '--theme-nav-start',
        navEnd: '--theme-nav-end',
        navText: '--theme-nav-text',
        navActive: '--theme-nav-active',
        navActiveText: '--theme-nav-active-text',
        ribbonBg: '--theme-ribbon-bg',
        menuBg: '--theme-menu-bg',
        menuText: '--theme-menu-text',
        pageBg: '--theme-page-bg',
        surface: '--theme-surface',
        text: '--theme-text',
        muted: '--theme-muted',
        border: '--theme-border',
        primary: '--theme-primary',
        primaryText: '--theme-primary-text',
        secondary: '--theme-secondary',
        secondaryText: '--theme-secondary-text',
        inputBg: '--theme-input-bg',
        inputText: '--theme-input-text',
        tableHead: '--theme-table-head',
        tableHeadText: '--theme-table-head-text',
        modalHeader: '--theme-modal-header',
        modalHeaderText: '--theme-modal-header-text',
        backdrop: '--theme-backdrop',
        success: '--theme-success',
        warning: '--theme-warning',
        danger: '--theme-danger',
        info: '--theme-info',
        heroStart: '--theme-hero-start',
        heroEnd: '--theme-hero-end',
        heroText: '--theme-hero-text',
        kpiEmployees: '--theme-kpi-employees',
        kpiBranches: '--theme-kpi-branches',
        kpiDepartments: '--theme-kpi-departments',
        kpiMale: '--theme-kpi-male',
        kpiFemale: '--theme-kpi-female',
        active: '--theme-active',
        inactive: '--theme-inactive'
    };

    const validHex = (value) => /^#[0-9a-f]{6}$/i.test(value);
    const normalize = (candidate) => Object.fromEntries(
        Object.entries(defaults).map(([key, fallback]) => [
            key,
            typeof candidate?.[key] === 'string' && validHex(candidate[key])
                ? candidate[key].toLowerCase()
                : fallback
        ])
    );

    const buildPreset = (overrides) => normalize({ ...defaults, ...overrides });
    const builtinPresets = {
        blue: buildPreset({}),
        teal: buildPreset({
            navStart: '#0f766e', navEnd: '#115e59', navActive: '#ccfbf1', navActiveText: '#115e59', navText: '#ffffff',
            ribbonBg: '#f0fdfa', menuBg: '#ffffff', menuText: '#153331', pageBg: '#f4fbf9', surface: '#ffffff',
            text: '#153331', muted: '#617b77', border: '#cfe4df', primary: '#0d9488', primaryText: '#ffffff',
            secondary: '#57716d', secondaryText: '#ffffff', inputBg: '#ffffff', inputText: '#153331',
            tableHead: '#e8f5f2', tableHeadText: '#153331', modalHeader: '#f0fdfa', modalHeaderText: '#153331', backdrop: '#0a2220',
            heroStart: '#0f766e', heroEnd: '#134e4a', heroText: '#ffffff', kpiEmployees: '#0d9488', kpiBranches: '#06b6d4',
            kpiDepartments: '#6366f1', kpiMale: '#3b82f6', kpiFemale: '#db2777', active: '#16a34a', inactive: '#e11d48'
        }),
        green: buildPreset({
            navStart: '#166534', navEnd: '#14532d', navActive: '#dcfce7', navActiveText: '#14532d', navText: '#ffffff',
            ribbonBg: '#f0fdf4', menuBg: '#ffffff', menuText: '#173322', pageBg: '#f5fbf6', surface: '#ffffff',
            text: '#173322', muted: '#667b6c', border: '#d4e6d8', primary: '#16a34a', primaryText: '#ffffff',
            secondary: '#64746a', secondaryText: '#ffffff', inputBg: '#ffffff', inputText: '#173322',
            tableHead: '#eaf6ed', tableHeadText: '#173322', modalHeader: '#f0fdf4', modalHeaderText: '#173322', backdrop: '#0b2112',
            heroStart: '#166534', heroEnd: '#14532d', heroText: '#ffffff', kpiEmployees: '#16a34a', kpiBranches: '#0d9488',
            kpiDepartments: '#6366f1', kpiMale: '#3b82f6', kpiFemale: '#d946ef', active: '#22c55e', inactive: '#ef4444'
        }),
        violet: buildPreset({
            navStart: '#5b21b6', navEnd: '#4c1d95', navActive: '#ede9fe', navActiveText: '#4c1d95', navText: '#ffffff',
            ribbonBg: '#f5f3ff', menuBg: '#ffffff', menuText: '#2d2144', pageBg: '#faf9ff', surface: '#ffffff',
            text: '#2d2144', muted: '#746b88', border: '#e2dcf1', primary: '#7c3aed', primaryText: '#ffffff',
            secondary: '#766c86', secondaryText: '#ffffff', inputBg: '#ffffff', inputText: '#2d2144',
            tableHead: '#f1edfc', tableHeadText: '#2d2144', modalHeader: '#f5f3ff', modalHeaderText: '#2d2144', backdrop: '#1d1234',
            heroStart: '#5b21b6', heroEnd: '#312e81', heroText: '#ffffff', kpiEmployees: '#7c3aed', kpiBranches: '#06b6d4',
            kpiDepartments: '#6366f1', kpiMale: '#3b82f6', kpiFemale: '#ec4899', active: '#22c55e', inactive: '#ef4444'
        }),
        dark: buildPreset({
            navStart: '#111827', navEnd: '#0f172a', navActive: '#334155', navActiveText: '#f8fafc', navText: '#f8fafc',
            ribbonBg: '#1f2937', menuBg: '#111827', menuText: '#f3f4f6', pageBg: '#111827', surface: '#1f2937',
            text: '#f3f4f6', muted: '#cbd5e1', border: '#374151', primary: '#3b82f6', primaryText: '#ffffff',
            secondary: '#64748b', secondaryText: '#ffffff', inputBg: '#111827', inputText: '#f9fafb',
            tableHead: '#273449', tableHeadText: '#f8fafc', modalHeader: '#1f2937', modalHeaderText: '#f8fafc', backdrop: '#020617',
            success: '#34d399', warning: '#fbbf24', danger: '#fb7185', info: '#38bdf8', heroStart: '#1e3a8a', heroEnd: '#312e81',
            heroText: '#ffffff', kpiEmployees: '#3b82f6', kpiBranches: '#22d3ee', kpiDepartments: '#818cf8',
            kpiMale: '#60a5fa', kpiFemale: '#f472b6', active: '#34d399', inactive: '#fb7185'
        })
    };

    const builtinPresetNames = {
        blue: 'Classic Blue',
        teal: 'Ocean Teal',
        green: 'Forest Green',
        violet: 'Royal Violet',
        dark: 'Dark Slate'
    };

    function loadQuickThemes() {
        let stored = [];
        try {
            const parsed = JSON.parse(window.localStorage.getItem(presetStorageKey) || '[]');
            if (Array.isArray(parsed)) stored = parsed;
        } catch (error) {
            stored = [];
        }

        const validStored = stored.filter((item) =>
            item && typeof item.id === 'string' && typeof item.name === 'string'
        );
        const builtins = Object.entries(builtinPresets).map(([id, theme]) => {
            const saved = validStored.find((item) => item.id === id && item.custom !== true);
            const editable = id !== 'blue';
            return {
                id,
                name: editable ? (saved?.name.trim().slice(0, 36) || builtinPresetNames[id]) : builtinPresetNames[id],
                theme: editable && saved?.theme ? normalize(saved.theme) : { ...theme },
                custom: false,
                editable
            };
        });
        const custom = validStored
            .filter((item) => item.custom === true && /^custom-[a-z0-9-]+$/i.test(item.id))
            .map((item) => ({
                id: item.id,
                name: item.name.trim().slice(0, 36) || 'My theme',
                theme: normalize(item.theme),
                custom: true,
                editable: true
            }));

        return [...builtins, ...custom];
    }

    let quickThemes = loadQuickThemes();

    function loadTheme() {
        try {
            const saved = window.localStorage.getItem(storageKey);
            return saved ? normalize(JSON.parse(saved)) : { ...defaults };
        } catch (error) {
            return { ...defaults };
        }
    }

    function hexToRgb(hex) {
        const value = hex.replace('#', '');
        return [0, 2, 4].map((index) => parseInt(value.slice(index, index + 2), 16)).join(', ');
    }

    function closeButtonFilter(hex) {
        const channels = hexToRgb(hex).split(',').map((channel) => Number(channel.trim()) / 255);
        const linear = channels.map((channel) => channel <= 0.04045
            ? channel / 12.92
            : Math.pow((channel + 0.055) / 1.055, 2.4));
        const luminance = (0.2126 * linear[0]) + (0.7152 * linear[1]) + (0.0722 * linear[2]);
        return luminance < 0.48 ? 'invert(1)' : 'none';
    }

    function luminance(hex) {
        const channels = hexToRgb(hex).split(',').map((channel) => Number(channel.trim()) / 255);
        const linear = channels.map((channel) => channel <= 0.04045
            ? channel / 12.92
            : Math.pow((channel + 0.055) / 1.055, 2.4));
        return (0.2126 * linear[0]) + (0.7152 * linear[1]) + (0.0722 * linear[2]);
    }

    function mixHex(first, second, amount) {
        const firstChannels = hexToRgb(first).split(',').map(Number);
        const secondChannels = hexToRgb(second).split(',').map(Number);
        const mixed = firstChannels.map((channel, index) => Math.round(
            (channel * (1 - amount)) + (secondChannels[index] * amount)
        ));
        return `#${mixed.map((channel) => channel.toString(16).padStart(2, '0')).join('')}`;
    }

    function readableText(background) {
        const dark = '#172338';
        const light = '#ffffff';
        const contrast = (first, second) => {
            const values = [luminance(first), luminance(second)].sort((a, b) => b - a);
            return (values[0] + 0.05) / (values[1] + 0.05);
        };
        return contrast(dark, background) >= contrast(light, background) ? dark : light;
    }

    function themeFromMainColors(baseTheme, colors) {
        const navStart = colors.navStart.toLowerCase();
        const primary = colors.primary.toLowerCase();
        const ribbonBg = colors.ribbonBg.toLowerCase();
        const navChanged = navStart !== baseTheme.navStart;
        const primaryChanged = primary !== baseTheme.primary;
        const ribbonChanged = ribbonBg !== baseTheme.ribbonBg;
        const navActive = navChanged || ribbonChanged
            ? mixHex(navStart, ribbonBg, luminance(ribbonBg) > 0.5 ? 0.78 : 0.48)
            : baseTheme.navActive;

        return normalize({
            ...baseTheme,
            navStart,
            navEnd: navChanged
                ? mixHex(navStart, '#000000', luminance(navStart) > 0.4 ? 0.12 : 0.2)
                : baseTheme.navEnd,
            navText: navChanged ? readableText(navStart) : baseTheme.navText,
            navActive,
            navActiveText: navChanged || ribbonChanged ? readableText(navActive) : baseTheme.navActiveText,
            primary,
            primaryText: primaryChanged ? readableText(primary) : baseTheme.primaryText,
            ribbonBg,
            heroStart: navChanged ? navStart : baseTheme.heroStart,
            heroEnd: navChanged ? mixHex(navStart, '#000000', 0.2) : baseTheme.heroEnd,
            heroText: navChanged ? readableText(navStart) : baseTheme.heroText,
            kpiEmployees: primaryChanged ? primary : baseTheme.kpiEmployees
        });
    }

    function updatePresetSelection(theme) {
        const activePreset = quickThemes.find((preset) =>
            Object.keys(defaults).every((key) => preset.theme[key] === theme[key])
        )?.id;

        document.querySelectorAll('[data-theme-preset]').forEach((button) => {
            const selected = button.dataset.themePreset === activePreset;
            button.classList.toggle('is-selected', selected);
            button.setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
    }

    function renderQuickThemes(theme) {
        const list = document.querySelector('[data-theme-presets-list]');
        if (!list) return;

        list.replaceChildren();
        quickThemes.forEach((preset) => {
            const item = document.createElement('div');
            item.className = 'app-theme-preset-item';

            const select = document.createElement('button');
            select.type = 'button';
            select.className = 'app-theme-preset';
            select.dataset.themePreset = preset.id;
            select.setAttribute('aria-pressed', 'false');
            if (preset.editable === false) {
                select.title = 'Classic Blue is the original theme and is locked';
            }

            const swatches = document.createElement('span');
            swatches.className = 'app-theme-preset__swatches';
            swatches.setAttribute('aria-hidden', 'true');
            ['navStart', 'primary', 'ribbonBg'].forEach((key) => {
                const swatch = document.createElement('i');
                swatch.style.backgroundColor = preset.theme[key];
                swatches.append(swatch);
            });

            const name = document.createElement('span');
            name.className = 'app-theme-preset__name';
            name.textContent = preset.name;
            select.append(swatches, name);

            if (preset.editable === false) {
                const lock = document.createElement('span');
                lock.className = 'app-theme-preset-lock';
                lock.setAttribute('role', 'img');
                lock.setAttribute('aria-label', 'Original theme, locked');
                lock.title = 'Original theme; cannot be edited or deleted';
                const icon = document.createElement('i');
                icon.className = 'bi bi-lock-fill';
                icon.setAttribute('aria-hidden', 'true');
                lock.append(icon);
                item.append(select, lock);
            } else {
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'app-theme-preset-edit';
                edit.dataset.themePresetEdit = preset.id;
                edit.setAttribute('aria-label', `Edit ${preset.name}`);
                edit.title = `Edit ${preset.name}`;
                const icon = document.createElement('i');
                icon.className = 'bi bi-pencil';
                icon.setAttribute('aria-hidden', 'true');
                edit.append(icon);
                item.append(select, edit);
            }
            list.append(item);
        });

        updatePresetSelection(theme);
    }

    function persistQuickThemes() {
        try {
            window.localStorage.setItem(presetStorageKey, JSON.stringify(quickThemes));
            return true;
        } catch (error) {
            window.alert('This browser could not save quick themes. Check its local storage settings and try again.');
            return false;
        }
    }

    let savedTheme = loadTheme();
    let draftTheme = { ...savedTheme };
    const root = document.documentElement;
    let themeTransitionTimer = null;
    let themeTransitionVersion = 0;

    function applyTheme(theme) {
        Object.entries(variables).forEach(([key, variable]) => {
            root.style.setProperty(variable, theme[key]);
        });
        root.style.setProperty('--accent', theme.navStart);
        root.style.setProperty('--accent2', theme.navEnd);
        root.style.setProperty('--topBlue', `linear-gradient(180deg, ${theme.navStart}, ${theme.navEnd})`);
        root.style.setProperty('--ribbonBlue', theme.ribbonBg);
        root.style.setProperty('--panel', theme.surface);
        root.style.setProperty('--ink', theme.text);
        root.style.setProperty('--bg', theme.pageBg);
        root.style.setProperty('--topTabText', theme.navText);
        root.style.setProperty('--topTabTextActive', theme.navText);
        root.style.setProperty('--subGroupTitleText', theme.primary);
        root.style.setProperty('--subTileText', theme.text);
        root.style.setProperty('--subTileTextActive', theme.navActiveText);
        root.style.setProperty('--rb-border', theme.border);
        root.style.setProperty('--primary-color', theme.primary);
        root.style.setProperty('--hover-bg', `color-mix(in srgb, ${theme.primary} 10%, white)`);
        root.style.setProperty('--bs-primary', theme.primary);
        root.style.setProperty('--bs-secondary', theme.secondary);
        root.style.setProperty('--bs-success', theme.success);
        root.style.setProperty('--bs-warning', theme.warning);
        root.style.setProperty('--bs-danger', theme.danger);
        root.style.setProperty('--bs-info', theme.info);
        root.style.setProperty('--bs-body-color', theme.text);
        root.style.setProperty('--bs-body-bg', theme.pageBg);
        root.style.setProperty('--bs-border-color', theme.border);
        root.style.setProperty('--bs-link-color', theme.primary);
        root.style.setProperty('--bs-link-hover-color', theme.primary);
        root.style.setProperty('--bs-secondary-color', theme.muted);
        root.style.setProperty('--bs-primary-rgb', hexToRgb(theme.primary));
        root.style.setProperty('--bs-secondary-rgb', hexToRgb(theme.secondary));
        root.style.setProperty('--bs-success-rgb', hexToRgb(theme.success));
        root.style.setProperty('--bs-warning-rgb', hexToRgb(theme.warning));
        root.style.setProperty('--bs-danger-rgb', hexToRgb(theme.danger));
        root.style.setProperty('--bs-info-rgb', hexToRgb(theme.info));
        root.style.setProperty('--theme-primary-rgb', hexToRgb(theme.primary));
        root.style.setProperty('--scrollThumb2', `rgba(${hexToRgb(theme.primary)}, .35)`);
        root.style.setProperty('--scrollThumb2Hover', `rgba(${hexToRgb(theme.primary)}, .55)`);
        root.style.setProperty('--bs-focus-ring-color', `color-mix(in srgb, ${theme.primary} 25%, transparent)`);
        root.style.setProperty('--theme-modal-close-filter', closeButtonFilter(theme.modalHeader));
        updatePresetSelection(theme);
    }

    function applyThemeWithTransition(theme, origin = null) {
        const transitionVersion = ++themeTransitionVersion;
        if (themeTransitionTimer) {
            window.clearTimeout(themeTransitionTimer);
            themeTransitionTimer = null;
        }

        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            root.classList.remove('theme-color-transitioning');
            applyTheme(theme);
            return;
        }

        if (typeof document.startViewTransition === 'function') {
            if (origin?.getBoundingClientRect) {
                const bounds = origin.getBoundingClientRect();
                root.style.setProperty('--theme-transition-x', `${bounds.left + (bounds.width / 2)}px`);
                root.style.setProperty('--theme-transition-y', `${bounds.top + (bounds.height / 2)}px`);
            }

            const transition = document.startViewTransition(() => applyTheme(theme));
            const clearRevealOrigin = () => {
                if (transitionVersion !== themeTransitionVersion) return;
                root.style.removeProperty('--theme-transition-x');
                root.style.removeProperty('--theme-transition-y');
            };
            transition.finished.then(clearRevealOrigin, clearRevealOrigin);
            return;
        }

        root.classList.add('theme-color-transitioning');
        // Resolve the transition rules before changing the theme variables.
        void window.getComputedStyle(root).transitionProperty;
        applyTheme(theme);

        themeTransitionTimer = window.setTimeout(() => {
            if (transitionVersion !== themeTransitionVersion) return;
            root.classList.remove('theme-color-transitioning');
            themeTransitionTimer = null;
        }, 700);
    }

    // Apply saved colors before the page paints; controls are wired after the modal exists.
    applyTheme(savedTheme);

    function syncInputs(theme) {
        document.querySelectorAll('[data-theme-picker]').forEach((input) => {
            const key = input.dataset.themePicker;
            if (theme[key]) input.value = theme[key];
        });
        document.querySelectorAll('[data-theme-hex]').forEach((input) => {
            const key = input.dataset.themeHex;
            if (theme[key]) {
                input.value = theme[key];
                input.removeAttribute('aria-invalid');
            }
        });
        updatePresetSelection(theme);
    }

    document.addEventListener('DOMContentLoaded', () => {
        const modalElement = document.getElementById('appThemeModal');
        if (!modalElement) return;

        const modal = window.bootstrap?.Modal?.getOrCreateInstance(modalElement);
        const presetList = modalElement.querySelector('[data-theme-presets-list]');
        const presetEditor = modalElement.querySelector('[data-theme-preset-editor]');
        const presetNameInput = modalElement.querySelector('[data-theme-preset-name]');
        const presetEditorTitle = modalElement.querySelector('[data-theme-preset-editor-title]');
        const presetSaveButton = modalElement.querySelector('[data-theme-preset-save]');
        const presetDeleteButton = modalElement.querySelector('[data-theme-preset-delete]');
        const pickers = modalElement.querySelectorAll('[data-theme-picker]');
        const hexInputs = modalElement.querySelectorAll('[data-theme-hex]');
        let editorMode = null;
        let editingPresetId = null;
        let editorBaseTheme = null;
        let editorPreviousDraftTheme = null;

        const presetColorValues = () => Object.fromEntries(['navStart', 'primary', 'ribbonBg'].map((key) => {
            const input = modalElement.querySelector(`[data-theme-preset-color="${key}"]`);
            return [key, input?.value.toLowerCase() || defaults[key]];
        }));

        const setPresetColorValues = (theme) => {
            ['navStart', 'primary', 'ribbonBg'].forEach((key) => {
                const picker = modalElement.querySelector(`[data-theme-preset-color="${key}"]`);
                const hex = modalElement.querySelector(`[data-theme-preset-hex="${key}"]`);
                if (picker) picker.value = theme[key];
                if (hex) {
                    hex.value = theme[key];
                    hex.removeAttribute('aria-invalid');
                }
            });
        };

        const finishPresetEditor = () => {
            if (presetEditor) presetEditor.hidden = true;
            editorMode = null;
            editingPresetId = null;
            editorBaseTheme = null;
            editorPreviousDraftTheme = null;
            presetNameInput?.removeAttribute('aria-invalid');
        };

        const cancelPresetEditor = () => {
            if (!editorMode) return;
            draftTheme = { ...editorPreviousDraftTheme };
            finishPresetEditor();
            syncInputs(draftTheme);
            applyTheme(draftTheme);
        };

        const openPresetEditor = (mode, preset = null) => {
            if (mode === 'edit' && preset?.editable === false) return;
            if (editorMode) cancelPresetEditor();
            editorMode = mode;
            editingPresetId = preset?.id || null;
            editorPreviousDraftTheme = { ...draftTheme };
            editorBaseTheme = preset ? { ...preset.theme } : { ...draftTheme };

            if (preset) {
                draftTheme = { ...preset.theme };
                syncInputs(draftTheme);
                applyTheme(draftTheme);
            }

            presetNameInput.value = preset?.name || '';
            presetNameInput.removeAttribute('aria-invalid');
            presetEditorTitle.textContent = mode === 'edit' ? `Edit ${preset.name}` : 'Add a quick theme';
            presetSaveButton.textContent = mode === 'edit' ? 'Save changes' : 'Save quick theme';
            presetDeleteButton.hidden = !(mode === 'edit' && preset?.custom);
            setPresetColorValues(editorBaseTheme);
            presetEditor.hidden = false;
        };

        const previewPresetColors = () => {
            if (!editorMode || !editorBaseTheme) return;
            const invalidHex = presetEditor.querySelector('[data-theme-preset-hex][aria-invalid="true"]');
            if (invalidHex) return;
            draftTheme = themeFromMainColors(editorBaseTheme, presetColorValues());
            syncInputs(draftTheme);
            applyTheme(draftTheme);
        };

        const savePreset = () => {
            if (!editorMode) return true;
            if (editorMode === 'edit' && quickThemes.find((preset) => preset.id === editingPresetId)?.editable === false) {
                return false;
            }
            const invalidInput = presetEditor.querySelector('[data-theme-preset-hex][aria-invalid="true"]');
            if (invalidInput) {
                invalidInput.focus();
                return false;
            }

            const name = presetNameInput.value.trim().slice(0, 36);
            if (!name) {
                presetNameInput.setAttribute('aria-invalid', 'true');
                presetNameInput.focus();
                return false;
            }

            const nextTheme = themeFromMainColors(editorBaseTheme, presetColorValues());
            const previousThemes = quickThemes;
            if (editorMode === 'edit') {
                quickThemes = quickThemes.map((preset) => preset.id === editingPresetId
                    ? { ...preset, name, theme: nextTheme }
                    : preset
                );
            } else {
                const id = `custom-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`;
                quickThemes = [...quickThemes, { id, name, theme: nextTheme, custom: true }];
            }

            if (!persistQuickThemes()) {
                quickThemes = previousThemes;
                renderQuickThemes(draftTheme);
                return false;
            }

            draftTheme = nextTheme;
            finishPresetEditor();
            renderQuickThemes(draftTheme);
            syncInputs(draftTheme);
            applyTheme(draftTheme);
            return true;
        };

        syncInputs(savedTheme);
        renderQuickThemes(savedTheme);

        presetList?.addEventListener('click', (event) => {
            const editButton = event.target.closest('[data-theme-preset-edit]');
            if (editButton) {
                const preset = quickThemes.find((item) => item.id === editButton.dataset.themePresetEdit);
                if (preset?.editable !== false) openPresetEditor('edit', preset);
                return;
            }

            const selectButton = event.target.closest('[data-theme-preset]');
            if (selectButton) {
                if (editorMode) cancelPresetEditor();
                const preset = quickThemes.find((item) => item.id === selectButton.dataset.themePreset);
                if (!preset) return;
                draftTheme = { ...preset.theme };
                syncInputs(draftTheme);
                applyThemeWithTransition(draftTheme, selectButton);
            }
        });

        document.getElementById('appThemeAddPresetBtn')?.addEventListener('click', () => {
            openPresetEditor('add');
        });

        presetEditor.querySelectorAll('[data-theme-preset-color]').forEach((input) => {
            input.addEventListener('input', () => {
                const key = input.dataset.themePresetColor;
                const hex = presetEditor.querySelector(`[data-theme-preset-hex="${key}"]`);
                if (hex) {
                    hex.value = input.value.toLowerCase();
                    hex.removeAttribute('aria-invalid');
                }
                previewPresetColors();
            });
        });

        presetEditor.querySelectorAll('[data-theme-preset-hex]').forEach((input) => {
            input.addEventListener('input', () => {
                const key = input.dataset.themePresetHex;
                const value = input.value.trim();
                const picker = presetEditor.querySelector(`[data-theme-preset-color="${key}"]`);
                if (!validHex(value)) {
                    input.setAttribute('aria-invalid', 'true');
                    return;
                }
                input.removeAttribute('aria-invalid');
                if (picker) picker.value = value.toLowerCase();
                previewPresetColors();
            });
        });

        presetNameInput?.addEventListener('input', () => presetNameInput.removeAttribute('aria-invalid'));
        presetEditor.querySelector('[data-theme-preset-save]')?.addEventListener('click', savePreset);
        presetEditor.querySelector('[data-theme-preset-cancel]')?.addEventListener('click', cancelPresetEditor);
        presetDeleteButton?.addEventListener('click', () => {
            const preset = quickThemes.find((item) => item.id === editingPresetId);
            if (!preset?.custom) return;
            if (!window.confirm(`Delete the quick theme "${preset.name}"?`)) return;
            const previousThemes = quickThemes;
            quickThemes = quickThemes.filter((item) => item.id !== editingPresetId);
            if (!persistQuickThemes()) {
                quickThemes = previousThemes;
                return;
            }
            draftTheme = { ...editorPreviousDraftTheme };
            finishPresetEditor();
            renderQuickThemes(draftTheme);
            syncInputs(draftTheme);
            applyTheme(draftTheme);
        });

        pickers.forEach((input) => {
            input.addEventListener('input', () => {
                const key = input.dataset.themePicker;
                if (!Object.prototype.hasOwnProperty.call(defaults, key)) return;
                draftTheme[key] = input.value.toLowerCase();
                const matchingHex = modalElement.querySelector(`[data-theme-hex="${key}"]`);
                if (matchingHex) {
                    matchingHex.value = draftTheme[key];
                    matchingHex.removeAttribute('aria-invalid');
                }
                if (editorBaseTheme) {
                    editorBaseTheme[key] = draftTheme[key];
                    const presetColor = modalElement.querySelector(`[data-theme-preset-color="${key}"]`);
                    const presetHex = modalElement.querySelector(`[data-theme-preset-hex="${key}"]`);
                    if (presetColor && presetHex) {
                        presetColor.value = draftTheme[key];
                        presetHex.value = draftTheme[key];
                        presetHex.removeAttribute('aria-invalid');
                    }
                }
                applyTheme(draftTheme);
            });
        });

        hexInputs.forEach((input) => {
            input.addEventListener('input', () => {
                const key = input.dataset.themeHex;
                const value = input.value.trim();
                if (!Object.prototype.hasOwnProperty.call(defaults, key)) return;
                if (!validHex(value)) {
                    input.setAttribute('aria-invalid', 'true');
                    return;
                }
                input.removeAttribute('aria-invalid');
                draftTheme[key] = value.toLowerCase();
                const matchingPicker = modalElement.querySelector(`[data-theme-picker="${key}"]`);
                if (matchingPicker) matchingPicker.value = draftTheme[key];
                if (editorBaseTheme) {
                    editorBaseTheme[key] = draftTheme[key];
                    const presetColor = modalElement.querySelector(`[data-theme-preset-color="${key}"]`);
                    const presetHex = modalElement.querySelector(`[data-theme-preset-hex="${key}"]`);
                    if (presetColor && presetHex) {
                        presetColor.value = draftTheme[key];
                        presetHex.value = draftTheme[key];
                        presetHex.removeAttribute('aria-invalid');
                    }
                }
                applyTheme(draftTheme);
            });
        });

        modalElement.addEventListener('show.bs.modal', () => {
            finishPresetEditor();
            draftTheme = { ...savedTheme };
            const advancedSection = modalElement.querySelector('.app-theme-advanced');
            if (advancedSection) advancedSection.open = false;
            const modalBody = modalElement.querySelector('.modal-body');
            if (modalBody) modalBody.scrollTop = 0;
            renderQuickThemes(draftTheme);
            syncInputs(draftTheme);
            applyTheme(draftTheme);
        });

        modalElement.addEventListener('hidden.bs.modal', () => {
            finishPresetEditor();
            draftTheme = { ...savedTheme };
            syncInputs(draftTheme);
            applyTheme(savedTheme);
        });

        document.getElementById('appThemeResetBtn')?.addEventListener('click', () => {
            finishPresetEditor();
            draftTheme = { ...defaults };
            syncInputs(draftTheme);
            applyTheme(draftTheme);
        });

        document.getElementById('appThemeSaveBtn')?.addEventListener('click', () => {
            if (editorMode && !savePreset()) return;
            const invalidInput = modalElement.querySelector('[data-theme-hex][aria-invalid="true"]');
            if (invalidInput) {
                invalidInput.focus();
                return;
            }

            try {
                window.localStorage.setItem(storageKey, JSON.stringify(draftTheme));
                savedTheme = { ...draftTheme };
                applyTheme(savedTheme);
                modal?.hide();
            } catch (error) {
                window.alert('This browser could not save the theme. Check its local storage settings and try again.');
            }
        });
    });
})();

<div class="modal fade" id="appThemeModal" tabindex="-1" aria-labelledby="appThemeModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content app-theme-modal">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="appThemeModalTitle">
                        <i class="bi bi-palette2 me-2" aria-hidden="true"></i>Color Theme Settings
                    </h5>
                    <p class="app-theme-intro mb-0">Adjust the colors used across navigation, controls, tables, dialogs, and the dashboard.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <section class="app-theme-quick-panel" aria-labelledby="appThemeQuickTitle">
                    <div class="app-theme-quick-heading">
                        <div>
                            <h6 id="appThemeQuickTitle">Quick themes</h6>
                            <p class="app-theme-intro mb-0">Classic Blue is the original theme and is locked. Edit other themes or add quick themes.</p>
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm" id="appThemeAddPresetBtn">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add quick theme
                        </button>
                    </div>

                    <div class="app-theme-preset-grid" role="group" aria-label="Theme presets" data-theme-presets-list></div>

                    <div class="app-theme-preset-editor" data-theme-preset-editor hidden>
                        <div class="app-theme-preset-editor__heading">
                            <div>
                                <h6 class="mb-1" data-theme-preset-editor-title>Add a quick theme</h6>
                                <p class="app-theme-intro mb-0">Choose three colors. The rest of this theme stays coordinated.</p>
                            </div>
                        </div>

                        <div class="app-theme-preset-name-field">
                            <label for="appThemePresetName">Theme name</label>
                            <input type="text" class="form-control" id="appThemePresetName" data-theme-preset-name maxlength="36" autocomplete="off" placeholder="e.g. Company Green" required>
                        </div>

                        <div class="app-theme-main-colors">
                            <div class="app-theme-main-color">
                                <label for="appThemePresetNav">Navigation</label>
                                <div class="app-theme-field__inputs">
                                    <input type="color" class="form-control form-control-color app-theme-picker" id="appThemePresetNav" data-theme-preset-color="navStart" aria-label="Navigation color">
                                    <input type="text" class="form-control app-theme-hex" data-theme-preset-hex="navStart" inputmode="text" autocomplete="off" maxlength="7" spellcheck="false" aria-label="Navigation color hex value">
                                </div>
                            </div>
                            <div class="app-theme-main-color">
                                <label for="appThemePresetPrimary">Main actions</label>
                                <div class="app-theme-field__inputs">
                                    <input type="color" class="form-control form-control-color app-theme-picker" id="appThemePresetPrimary" data-theme-preset-color="primary" aria-label="Main action color">
                                    <input type="text" class="form-control app-theme-hex" data-theme-preset-hex="primary" inputmode="text" autocomplete="off" maxlength="7" spellcheck="false" aria-label="Main action color hex value">
                                </div>
                            </div>
                            <div class="app-theme-main-color">
                                <label for="appThemePresetRibbon">Ribbon background</label>
                                <div class="app-theme-field__inputs">
                                    <input type="color" class="form-control form-control-color app-theme-picker" id="appThemePresetRibbon" data-theme-preset-color="ribbonBg" aria-label="Ribbon background color">
                                    <input type="text" class="form-control app-theme-hex" data-theme-preset-hex="ribbonBg" inputmode="text" autocomplete="off" maxlength="7" spellcheck="false" aria-label="Ribbon background hex value">
                                </div>
                            </div>
                        </div>

                        <div class="app-theme-preset-editor__actions">
                            <button type="button" class="btn btn-outline-danger btn-sm me-auto" data-theme-preset-delete hidden>Delete theme</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-theme-preset-cancel>Cancel</button>
                            <button type="button" class="btn btn-primary btn-sm" data-theme-preset-save>Save quick theme</button>
                        </div>
                    </div>
                    <p class="app-theme-intro app-theme-save-hint mb-0">Premade themes, including Royal Violet, are included with the app. Themes you add or edit are saved in this browser. Save Theme keeps your current theme in this browser.</p>
                </section>

                <details class="app-theme-advanced">
                    <summary>
                        <span>Advanced color settings</span>
                        <span class="app-theme-advanced__count">40 individual colors</span>
                    </summary>

                    <div class="app-theme-advanced__body">
                        <p class="app-theme-intro mb-2">Changes preview immediately. Save to keep this theme in this browser, or cancel to discard your edits.</p>

                        @php
                            $themeColorGroups = [
                                'Navigation and menus' => [
                                    'navStart' => 'Top navigation start',
                                    'navEnd' => 'Top navigation end',
                                    'navText' => 'Top navigation text',
                                    'navActive' => 'Selected navigation tab',
                                    'navActiveText' => 'Selected navigation text',
                                    'ribbonBg' => 'Ribbon background',
                                    'menuBg' => 'Dropdown menu background',
                                    'menuText' => 'Dropdown menu text',
                                ],
                                'Pages and content' => [
                                    'pageBg' => 'Page background',
                                    'surface' => 'Cards and panels',
                                    'text' => 'Main text',
                                    'muted' => 'Secondary text',
                                    'border' => 'Borders and separators',
                                ],
                                'Buttons, forms, and tables' => [
                                    'primary' => 'Primary actions and links',
                                    'primaryText' => 'Primary action text',
                                    'secondary' => 'Secondary actions',
                                    'secondaryText' => 'Secondary action text',
                                    'inputBg' => 'Input background',
                                    'inputText' => 'Input text',
                                    'tableHead' => 'Table header background',
                                    'tableHeadText' => 'Table header text',
                                ],
                                'Dialogs and status colors' => [
                                    'modalHeader' => 'Modal header background',
                                    'modalHeaderText' => 'Modal header text',
                                    'backdrop' => 'Modal overlay',
                                    'success' => 'Success',
                                    'warning' => 'Warning',
                                    'danger' => 'Danger',
                                    'info' => 'Information',
                                ],
                                'Dashboard colors' => [
                                    'heroStart' => 'Dashboard hero start',
                                    'heroEnd' => 'Dashboard hero end',
                                    'heroText' => 'Dashboard hero text',
                                    'kpiEmployees' => 'Employees accent',
                                    'kpiBranches' => 'Branches accent',
                                    'kpiDepartments' => 'Departments accent',
                                    'kpiMale' => 'Male workforce accent',
                                    'kpiFemale' => 'Female workforce accent',
                                    'active' => 'Active workforce accent',
                                    'inactive' => 'Inactive workforce accent',
                                ],
                            ];
                        @endphp

                        @foreach($themeColorGroups as $groupTitle => $fields)
                            <section class="app-theme-group" aria-label="{{ $groupTitle }}">
                                <h6 class="app-theme-group__title">{{ $groupTitle }}</h6>
                                <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-2">
                                    @foreach($fields as $key => $label)
                                        <div class="col">
                                            <div class="app-theme-field">
                                                <label for="appThemeText-{{ $key }}">{{ $label }}</label>
                                                <div class="app-theme-field__inputs">
                                                    <input
                                                        type="color"
                                                        class="form-control form-control-color app-theme-picker"
                                                        data-theme-picker="{{ $key }}"
                                                        aria-label="Choose {{ strtolower($label) }}">
                                                    <input
                                                        type="text"
                                                        class="form-control app-theme-hex"
                                                        id="appThemeText-{{ $key }}"
                                                        data-theme-hex="{{ $key }}"
                                                        inputmode="text"
                                                        autocomplete="off"
                                                        maxlength="7"
                                                        spellcheck="false"
                                                        aria-label="Hex value for {{ strtolower($label) }}">
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                </details>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary me-auto" id="appThemeResetBtn">Restore defaults</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="appThemeSaveBtn">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>Save Theme
                </button>
            </div>
        </div>
    </div>
</div>

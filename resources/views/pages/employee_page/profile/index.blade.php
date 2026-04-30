<style>
    /* Ultra-Premium Portfolio Biodata System */
    .employee-profile-modal .modal-content {
        border-radius: 40px;
        border: none;
        background: #ffffff;
        box-shadow: 0 50px 120px -20px rgba(15, 23, 42, 0.3);
        overflow: hidden;
    }

    .employee-profile-modal .modal-header {
        display: none;
    }

    .employee-profile-modal .modal-body {
        padding: 0 !important;
        position: relative;
        background: #f8fafc;
    }

    /* Premium Designer Close Button */
    .portfolio-close {
        position: absolute;
        top: 24px;
        right: 24px;
        z-index: 100;
        width: 44px;
        height: 44px;
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.2);
        border-radius: 16px;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        backdrop-filter: blur(12px);
        transition: all 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
        cursor: pointer;
    }

    .portfolio-close:hover {
        background: #ef4444;
        border-color: #ef4444;
        transform: rotate(90deg) scale(1.1);
        box-shadow: 0 10px 20px rgba(239, 68, 68, 0.3);
    }

    /* Hero Header Area - Compacted */
    .portfolio-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        padding: 60px 64px 70px;
        color: white;
        position: relative;
        overflow: hidden;
    }

    .portfolio-hero::before {
        content: "";
        position: absolute;
        top: -50%;
        right: -10%;
        width: 600px;
        height: 600px;
        background: radial-gradient(circle, rgba(37, 99, 235, 0.15) 0%, transparent 70%);
        filter: blur(60px);
        z-index: 0;
    }

    .portfolio-name {
        font-size: 3.5rem;
        font-weight: 900;
        letter-spacing: -0.05em;
        line-height: 1;
        margin-bottom: 12px;
        background: linear-gradient(to bottom, #ffffff, #94a3b8);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        position: relative;
        z-index: 2;
    }

    .portfolio-subtitle {
        font-size: 1.1rem;
        font-weight: 600;
        color: #94a3b8;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        display: flex;
        align-items: center;
        gap: 20px;
        position: relative;
        z-index: 2;
    }

    .portfolio-subtitle::after {
        content: "";
        flex: 1;
        height: 1px;
        background: linear-gradient(to right, rgba(148, 163, 184, 0.3), transparent);
    }

    /* Main Content Area */
    .portfolio-main-content {
        padding: 0 64px 64px;
        position: relative;
        margin-top: -110px;
        z-index: 10;
    }

    /* Identity Photo - Aligned to Right & Clickable */
    .identity-container-right {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 32px;
    }

    .biodata-photo-clickable {
        width: 192px; /* 2x2 */
        height: 192px;
        border-radius: 28px;
        overflow: hidden;
        background: white;
        padding: 12px;
        box-shadow: 0 30px 60px -12px rgba(15, 23, 42, 0.25);
        border: 1px solid rgba(0, 0, 0, 0.05);
        cursor: pointer;
        position: relative;
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }

    .biodata-photo-clickable:hover {
        transform: translateY(-8px) scale(1.02);
        box-shadow: 0 40px 80px -15px rgba(37, 99, 235, 0.3);
        border-color: rgba(37, 99, 235, 0.2);
    }

    .photo-inner {
        width: 100%;
        height: 100%;
        border-radius: 20px;
        overflow: hidden;
        background: #f1f5f9;
        position: relative;
    }

    .photo-inner img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .photo-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(15, 23, 42, 0.6);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        opacity: 0;
        transition: opacity 0.3s;
        backdrop-filter: blur(4px);
    }

    .biodata-photo-clickable:hover .photo-overlay {
        opacity: 1;
    }

    .photo-overlay i {
        font-size: 2rem;
        color: white;
        margin-bottom: 8px;
    }

    .photo-overlay span {
        color: white;
        font-size: 0.7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.1em;
    }

    /* Content Layout */
    .data-sections {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 32px;
    }

    .data-card {
        background: #ffffff;
        border-radius: 32px;
        padding: 40px;
        border: 1px solid rgba(0, 0, 0, 0.02);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.02);
    }

    .data-card.full-width {
        grid-column: span 2;
    }

    .section-label {
        font-size: 0.75rem;
        font-weight: 800;
        color: #2563eb;
        text-transform: uppercase;
        letter-spacing: 0.2em;
        margin-bottom: 32px;
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .section-label::after {
        content: "";
        flex: 1;
        height: 1px;
        background: #f1f5f9;
    }

    .info-item {
        display: flex;
        align-items: center;
        gap: 20px;
        margin-bottom: 24px;
    }

    .info-icon {
        width: 44px;
        height: 44px;
        background: #f8fafc;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        color: #64748b;
        border: 1px solid rgba(0, 0, 0, 0.02);
    }

    .info-content {
        display: flex;
        flex-direction: column;
    }

    .info-label {
        font-size: 0.65rem;
        font-weight: 700;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .info-value {
        font-size: 1.05rem;
        font-weight: 700;
        color: #1e293b;
    }

    /* Upload Modal Styling */
    #uploadPhotoModal .modal-content {
        border-radius: 32px;
        border: none;
        padding: 40px;
        background: #ffffff;
        box-shadow: 0 40px 100px rgba(0, 0, 0, 0.4);
    }

    #uploadPhotoModal .btn-save {
        background: #0f172a;
        color: white;
        border-radius: 16px;
        padding: 16px;
        font-weight: 800;
        width: 100%;
        margin-top: 24px;
        border: none;
        transition: all 0.3s;
    }

    #uploadPhotoModal .btn-save:hover {
        background: #2563eb;
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(37, 99, 235, 0.2);
    }

    @media (max-width: 992px) {
        .data-sections {
            grid-template-columns: 1fr;
        }
        .data-card.full-width {
            grid-column: span 1;
        }
        .portfolio-name {
            font-size: 2.5rem;
        }
        .identity-container-right {
            justify-content: center;
        }
    }
</style>

<div class="modal fade employee-profile-modal" id="employeeProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-body">
                <button type="button" class="portfolio-close" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i>
                </button>

                <div class="portfolio-hero">
                    <div class="portfolio-title-area">
                        <h1 class="portfolio-name">{{ $employeeDisplayName }}</h1>
                        <div class="portfolio-subtitle">
                            {{ $employeeProfile?->branchDetail?->name ?? 'No branch assigned' }}
                            {!! $employeeProfile?->department?->name ? '&bull; ' . e($employeeProfile->department->name) : '' !!}
                            {!! $employeeProfile?->position?->title ? '&bull; ' . e($employeeProfile->position->title) : '' !!}
                        </div>
                    </div>
                </div>

                <div class="portfolio-main-content">
                    <div class="identity-container-right">
                        <div class="biodata-photo-clickable" data-bs-toggle="modal" data-bs-target="#uploadPhotoModal">
                            <div class="photo-inner" id="employeeProfilePhotoPreview">
                                @if($employeePhotoUrl)
                                    <img src="{{ $employeePhotoUrl }}" alt="{{ $employeeDisplayName }}">
                                @else
                                    <div class="d-flex align-items-center justify-content-center h-100 fs-1 fw-bold text-muted">
                                        {{ $userInitials }}
                                    </div>
                                @endif
                                <div class="photo-overlay">
                                    <i class="bi bi-camera-fill"></i>
                                    <span>Update Portrait</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="data-sections">
                        <!-- Professional Record -->
                        <div class="data-card">
                            <div class="section-label">Professional Record</div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-hash"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Employee Code</span>
                                    <span class="info-value">{{ $employeeProfile?->ecode ?: '—' }}</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-calendar-check"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Date Joined</span>
                                    <span class="info-value">{{ $employeeProfile?->entrydate ? \Carbon\Carbon::parse($employeeProfile->entrydate)->format('F d, Y') : '—' }}</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-person-lock"></i></div>
                                <div class="info-content">
                                    <span class="info-label">System Account</span>
                                    <span class="info-value text-primary">{{ $employeeProfile?->accname ?: ($authUser?->username ?: '—') }}</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-geo-alt"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Current Branch</span>
                                    <span class="info-value">{{ $employeeProfile?->branchDetail?->name ?? '—' }}</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-person-up"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Immediate Supervisor</span>
                                    <span class="info-value">{{ $employeeProfile?->supervisor?->full_name ?? 'Not Assigned' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Contact & Official Records -->
                        <div class="data-card">
                            <div class="section-label">Contact & Official Records</div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-telephone"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Primary Mobile</span>
                                    <span class="info-value">{{ $employeeProfileInfo?->contactno ?: '—' }}</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-envelope-at"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Email Address</span>
                                    <span class="info-value text-break" style="font-size: 0.95rem;">{{ $employeeProfileInfo?->emailadd ?: '—' }}</span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-credit-card-2-front"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Government ID Numbers</span>
                                    <span class="info-value" style="font-size: 0.85rem; color: #64748b;">
                                        SSS: {{ $employeeProfile?->sssno ?: '—' }} | TIN: {{ $employeeProfile?->tin ?: '—' }}<br>
                                        PhilHealth: {{ $employeeProfile?->philno ?: '—' }} | Pag-IBIG: {{ $employeeProfile?->pagibigmid ?: '—' }}
                                    </span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-icon"><i class="bi bi-bank"></i></div>
                                <div class="info-content">
                                    <span class="info-label">Payroll Account</span>
                                    <span class="info-value">{{ $employeeProfile?->bankacc ?: 'No bank account on record' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Personal Identity -->
                        <div class="data-card full-width">
                            <div class="section-label">Personal Identity</div>
                            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px;">
                                <div class="info-item">
                                    <div class="info-icon"><i class="bi bi-calendar-event"></i></div>
                                    <div class="info-content">
                                        <span class="info-label">Birth Date</span>
                                        <span class="info-value">{{ $employeeProfileInfo?->bdate ? \Carbon\Carbon::parse($employeeProfileInfo->bdate)->format('F d, Y') : '—' }}</span>
                                    </div>
                                </div>
                                <div class="info-item">
                                    <div class="info-icon"><i class="bi bi-heart"></i></div>
                                    <div class="info-content">
                                        <span class="info-label">Civil Status</span>
                                        <span class="info-value">{{ $employeeProfileInfo?->civilStatus?->name ?? '—' }}</span>
                                    </div>
                                </div>
                                <div class="info-item">
                                    <div class="info-icon"><i class="bi bi-flag"></i></div>
                                    <div class="info-content">
                                        <span class="info-label">Citizenship</span>
                                        <span class="info-value">{{ $employeeProfileInfo?->citizenship ?: '—' }}</span>
                                    </div>
                                </div>
                                <div class="info-item">
                                    <div class="info-icon"><i class="bi bi-person-vcard"></i></div>
                                    <div class="info-content">
                                        <span class="info-label">Demographics</span>
                                        <span class="info-value">
                                            {{ $employeeProfileInfo?->age ?: '—' }} Years Old
                                            @if($employeeProfileInfo?->sexDetail?->sexdesc)
                                                &bull; {{ $employeeProfileInfo->sexDetail->sexdesc }}
                                            @endif
                                        </span>
                                    </div>
                                </div>
                                <div class="info-item" style="grid-column: span 2;">
                                    <div class="info-icon"><i class="bi bi-house-door"></i></div>
                                    <div class="info-content">
                                        <span class="info-label">Residential Address</span>
                                        <span class="info-value" style="line-height: 1.4;">{{ $employeeAddress ?: 'No address recorded.' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Emergency Contact -->
                        <div class="data-card full-width" style="background: #f8fafc; border: 1px dashed #cbd5e1;">
                            <div class="section-label">Emergency Contact</div>
                            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 24px;">
                                <div class="info-item">
                                    <div class="info-icon text-danger"><i class="bi bi-shield-exclamation"></i></div>
                                    <div class="info-content">
                                        <span class="info-label text-danger">Contact Person</span>
                                        <span class="info-value">{{ $employeeProfileInfo?->contactpemer ?: '—' }}</span>
                                    </div>
                                </div>
                                <div class="info-item">
                                    <div class="info-icon text-danger"><i class="bi bi-phone"></i></div>
                                    <div class="info-content">
                                        <span class="info-label text-danger">Emergency Hotline</span>
                                        <span class="info-value">{{ $employeeProfileInfo?->contactnoemer ?: '—' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Secondary Modal for Photo Upload -->
<div class="modal fade" id="uploadPhotoModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="fw-black m-0">Change Portrait</h4>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <p class="text-muted small mb-4">Select a high-resolution square (2x2) image for your official record.</p>
            <form id="employeeProfilePhotoForm">
                @csrf
                <div class="mb-4">
                    <input type="file" id="employeeProfilePhotoInput" name="profile_photo" accept=".jpg,.jpeg,.png,.webp" class="form-control shadow-sm p-3">
                </div>
                <button type="submit" class="btn-save" id="employeeProfilePhotoSubmit">
                    Save New Portrait
                </button>
            </form>
        </div>
    </div>
</div>

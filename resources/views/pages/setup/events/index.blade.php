@extends('layouts.app')

@section('title', 'Events')

@push('styles')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.draw/1.0.4/leaflet.draw.css" crossorigin="anonymous">
<style>
    #eventLocationMap { width: 100%; height: 340px; min-height: 280px; border: 1px solid var(--bs-border-color); border-radius: .375rem; overflow: hidden; background: #f8f9fa; }
    #eventLocationMap .leaflet-tile { max-width: none; max-height: none; }
    #eventMapStatus { position: absolute; left: .75rem; bottom: .75rem; z-index: 500; max-width: calc(100% - 1.5rem); }
    #eventLocationResults { top: 100%; left: 0; max-height: 220px; overflow-y: auto; z-index: 1060; }
    #eventLocationResults .list-group-item { cursor: pointer; }
    #eventLocationResults .list-group-item:hover { background-color: var(--bs-light); }
    #eventLocationMap .leaflet-control-attribution { font-size: 10px; }
    #eventLocationMap .leaflet-draw-toolbar a { background-color: #fff; }
    #eventLocationMap.event-geofence-drawing { cursor: crosshair !important; touch-action: none; }
    #eventEmployeeOptions { max-height: 230px; overflow-y: auto; }
    #eventEmployeeOptions .event-employee-option { cursor: pointer; }
    #eventEmployeeOptions .event-employee-option:hover { background-color: var(--bs-light); }
    #eventEmployeeOptions .event-employee-code { font-size: .78rem; color: var(--bs-secondary-color); }
    #eventModal .modal-body { overflow-y: auto; padding-bottom: 2rem; }
    #eventModal .modal-footer { flex-shrink: 0; background: var(--bs-modal-bg, #fff); }
    @media (max-width: 576px) {
        #eventLocationMap { height: 280px; min-height: 240px; }
        #eventModal .modal-body { padding-bottom: 1.5rem; }
    }
</style>
@endpush

@section('content')
<div id="events" class="page-section">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Events</h5>
                <small class="text-muted">Manage company events and locations</small>
            </div>
            <div class="d-flex align-items-center">
                <input type="text" id="eventSearch" class="form-control form-control-sm me-2 table-search" placeholder="Search events..." style="width: 250px;">
                @can('create events')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openEventModal()">
                    <i class="fas fa-plus me-1"></i> New Event
                </button>
                @endcan
            </div>
        </div>
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="eventTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="60">No.</th>
                            <th>Event Title</th>
                            <th width="120">Date</th>
                            <th width="100">Time</th>
                            <th>Address</th>
                            <th width="170">Location</th>
                            <th width="140" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="eventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="eventForm" class="modal-content border-0 shadow-lg rounded-3">
            @csrf
            <input type="hidden" name="id">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold"><i class="fas fa-calendar-alt me-2 text-primary"></i><span id="eventModalTitle">Add Event</span></h5>
                    <small class="text-muted">Fill in the event information below</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-4">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label">Event Title</label>
                        <input type="text" class="form-control" name="title" placeholder="Annual Company Meeting" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Enter event details"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Date</label>
                        <input type="date" class="form-control" name="event_date" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Time</label>
                        <input type="time" class="form-control" name="event_time" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Address</label>
                        <input type="text" class="form-control" name="address" placeholder="National Highway, Brgy. Raniag, Ramon, Isabela, 3319">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Assign Employees</label>
                        <div id="eventEmployeePicker" class="border rounded p-2">
                            <div class="input-group input-group-sm mb-2">
                                <span class="input-group-text" aria-hidden="true"><i class="fas fa-search"></i></span>
                                <input type="search" class="form-control" id="eventEmployeeSearch" placeholder="Search employee name or code" autocomplete="off">
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Employee selection actions">
                                    <button type="button" class="btn btn-outline-secondary" id="eventEmployeeSelectVisible">Select visible</button>
                                    <button type="button" class="btn btn-outline-secondary" id="eventEmployeeClear">Clear</button>
                                </div>
                                <span id="eventEmployeeSelectedCount" class="small text-muted" aria-live="polite">0 employees selected</span>
                            </div>
                            <div id="eventEmployeeOptions" class="border rounded" role="listbox" aria-multiselectable="true"></div>
                            <select class="d-none" name="employee_ids[]" id="eventEmployees" multiple aria-hidden="true"></select>
                        </div>
                        <small class="text-muted">Only assigned employees will see this event in the mobile app.</small>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Location / Geolocation</label>
                        <div class="mb-3 position-relative">
                            <label class="form-label small text-muted mb-1" for="eventLocationSearch">Search location</label>
                            <input type="search" class="form-control" id="eventLocationSearch" autocomplete="off" placeholder="Search an address, establishment, barangay, city, or landmark">
                            <div id="eventLocationResults" class="list-group position-absolute w-100 d-none"></div>
                            <small class="text-muted">Select a result, click the map, or drag the pin to set the event location.</small>
                        </div>
                        <div class="position-relative">
                            <div id="eventLocationMap" role="application" aria-label="Event location map"></div>
                            <div id="eventMapStatus" class="alert alert-warning small py-2 px-3 mb-0 d-none" role="status" aria-live="polite"></div>
                        </div>
                        <small class="text-muted d-block mt-2">Click anywhere on the map to place the pin. Use the map controls to zoom or edit a boundary.</small>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1" for="eventLatitude">Latitude</label>
                                <input type="number" class="form-control" id="eventLatitude" name="latitude" min="-90" max="90" step="0.0000001" inputmode="decimal" placeholder="e.g. 16.123456">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1" for="eventLongitude">Longitude</label>
                                <input type="number" class="form-control" id="eventLongitude" name="longitude" min="-180" max="180" step="0.0000001" inputmode="decimal" placeholder="e.g. 121.654321">
                            </div>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1" for="eventGeofenceRadius">Range / Radius</label>
                                <input type="number" class="form-control" id="eventGeofenceRadius" name="geofence_radius" min="0.001" step="0.001" inputmode="decimal" value="100">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1" for="eventGeofenceUnit">Unit</label>
                                <select class="form-select" id="eventGeofenceUnit" name="geofence_unit">
                                    <option value="meters">Meters</option>
                                    <option value="kilometers">Kilometers</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1" for="eventGeofenceShape">Geofence shape</label>
                                <select class="form-select" id="eventGeofenceShape" name="geofence_shape">
                                    <option value="circle">Circle</option>
                                    <option value="polygon">Polygon</option>
                                    <option value="square">Square</option>
                                    <option value="rectangle">Rectangle</option>
                                </select>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="getEventLocation"><i class="fas fa-location-crosshairs me-1"></i> Get Current Location</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="eventDrawPolygon"><i class="fas fa-draw-polygon me-1"></i> Draw Boundary</button>
                            <button type="button" class="btn btn-outline-danger btn-sm" id="eventClearPolygon"><i class="fas fa-eraser me-1"></i> Clear Boundary</button>
                        </div>
                        <input type="hidden" id="eventGeofencePolygon" name="geofence_polygon" value="">
                        <div id="eventPolygonMessage" class="small text-muted mt-2">Square and rectangle boundaries use the configured range around the pin automatically. Use Edit Boundary to customize them.</div>
                        <div id="eventGeolocationMessage" class="small mt-2" role="status" aria-live="polite"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                @canany(['create events', 'update events'])
                <button type="submit" class="btn btn-primary px-4" id="eventModalSubmit"><i class="fas fa-save me-1"></i> Save Event</button>
                @endcanany
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
window.eventMapConfig = {
    mapboxAccessToken: @json(config('services.mapbox.access_token')),
};
window.eventRoutes = {
    load: "{{ route('setup.events.load') }}",
    create: "{{ route('setup.events.store') }}",
    update: "{{ route('setup.events.update') }}",
    delete: "{{ route('setup.events.destroy') }}"
};
window.eventPermissions = {
    create: @can('create events') true @else false @endcan,
    update: @can('update events') true @else false @endcan,
    delete: @can('delete events') true @else false @endcan
};
</script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.draw/1.0.4/leaflet.draw.js" crossorigin="anonymous"></script>
<script src="{{ asset('js/setup/events.js') }}?v={{ filemtime(public_path('js/setup/events.js')) }}"></script>
@endsection

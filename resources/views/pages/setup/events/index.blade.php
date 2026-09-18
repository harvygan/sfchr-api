@extends('layouts.app')

@section('title', 'Events')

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
                        <select class="form-select" name="employee_ids[]" id="eventEmployees" multiple size="5"></select>
                        <small class="text-muted">Only assigned employees will see this event in the mobile app.</small>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Location / Geolocation</label>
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
                        <button type="button" class="btn btn-outline-secondary btn-sm mt-3" id="getEventLocation"><i class="fas fa-location-crosshairs me-1"></i> Get Current Location</button>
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
<script src="{{ asset('js/setup/events.js') }}?v={{ filemtime(public_path('js/setup/events.js')) }}"></script>
@endsection

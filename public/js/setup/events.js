let eventTable;

$(function () {
  eventTable = $('#eventTable').DataTable({
    processing: true, paging: true, searching: true, ordering: false, lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [{ targets: 6, orderable: false, searchable: false, className: 'text-end' }]
  });

  loadEvents();
  $('#eventSearch').on('keyup', function () { eventTable.search(this.value).draw(); });
  $('#getEventLocation').on('click', getEventLocation);
  $('#eventForm').on('submit', saveEvent);
});

function loadEvents() {
  ajaxRequest({ method: 'GET', url: window.eventRoutes.load, data: null, successCallback: response => { window.eventEmployees = response.data.employees || []; renderEvents(response.data.events || []); } });
}

function renderEvents(events) {
  eventTable.clear();
  eventTable.rows.add(events.map((row, index) => {
    const location = row.latitude !== null && row.longitude !== null ? `${row.latitude}, ${row.longitude}` : '—';
    const actions = `${window.eventPermissions.update ? `<button class="btn btn-sm btn-outline-success me-1" title="Edit" onclick='openEventModal(${JSON.stringify(row)})'><i class="fas fa-edit"></i></button>` : ''}${window.eventPermissions.delete ? `<button class="btn btn-sm btn-outline-danger" title="Delete" onclick='deleteEvent(${row.id}, ${JSON.stringify(row.title || '')})'><i class="fas fa-trash"></i></button>` : ''}`;
    return [index + 1, escapeEventHtml(row.title || ''), row.event_date || '', String(row.event_time || '').slice(0, 5), escapeEventHtml(row.address || '—'), `<span class="text-nowrap"><i class="fas fa-map-marker-alt text-muted me-1"></i>${location}</span>`, actions];
  })).draw();
}

function escapeEventHtml(value) { return $('<div>').text(value).html(); }

function openEventModal(event = null) {
  $('#eventForm')[0].reset();
  $('#eventForm input[name="id"]').val(event?.id || '');
  populateEventEmployees(event?.assignments || []);
  $('#eventModalTitle').text(event ? 'Update Event' : 'Add Event');
  $('#eventModalSubmit').html(`<i class="fas fa-save me-1"></i> ${event ? 'Update Event' : 'Save Event'}`);
  if (event) {
    $('#eventForm input[name="title"]').val(event.title || '');
    $('#eventForm textarea[name="description"]').val(event.description || '');
    $('#eventForm input[name="event_date"]').val(event.event_date || '');
    $('#eventForm input[name="event_time"]').val(String(event.event_time || '').slice(0, 5));
    $('#eventForm input[name="address"]').val(event.address || '');
    $('#eventLatitude').val(event.latitude ?? '');
    $('#eventLongitude').val(event.longitude ?? '');
  }
  showEventGeolocationMessage('', false);
  $('#eventModal').modal('show');
}

function populateEventEmployees(assignments) {
  const selected = new Set((assignments || []).map(a => String(a.employee_id)));
  const select = $('#eventEmployees').empty();
  (window.eventEmployees || []).forEach(employee => {
    const name = [employee.fname, employee.mname, employee.lname].filter(Boolean).join(' ') || employee.ecode || `Employee ${employee.id}`;
    const option = $('<option>').val(employee.id).text(`${name} (${employee.ecode || 'no code'})`);
    option.prop('selected', selected.has(String(employee.id)));
    select.append(option);
  });
}

function saveEvent(e) {
  e.preventDefault();
  const form = new FormData(e.currentTarget);
  const data = Object.fromEntries(form.entries());
  // Send the form token as well as the shared AJAX header. This keeps event
  // create/update valid when the page is opened through the LAN IP.
  data._token = data._token || $('meta[name="csrf-token"]').attr('content') || '';
  data.employee_ids = $('#eventEmployees').val() || [];
  const isUpdate = Boolean(data.id);
  if (!validateEventCoordinates(data)) return;
  ajaxRequest({
    method: isUpdate ? 'PUT' : 'POST', url: isUpdate ? window.eventRoutes.update : window.eventRoutes.create, data,
    successCallback: response => { if (response.success) { $('#eventModal').modal('hide'); Swal.fire({ icon: 'success', title: isUpdate ? 'Event Updated!' : 'Event Saved!', text: response.message, timer: 2000, showConfirmButton: false }); loadEvents(); } },
    errorCallback: error => showEventError(error)
  });
}

function validateEventCoordinates(data) {
  const latitude = data.latitude === '' ? null : Number(data.latitude);
  const longitude = data.longitude === '' ? null : Number(data.longitude);
  if (latitude !== null && (!Number.isFinite(latitude) || latitude < -90 || latitude > 90)) { showEventGeolocationMessage('Latitude must be between -90 and 90.', true); $('#eventLatitude').trigger('focus'); return false; }
  if (longitude !== null && (!Number.isFinite(longitude) || longitude < -180 || longitude > 180)) { showEventGeolocationMessage('Longitude must be between -180 and 180.', true); $('#eventLongitude').trigger('focus'); return false; }
  return true;
}

function getEventLocation() {
  if (!navigator.geolocation) { showEventGeolocationMessage('Geolocation is not supported by this browser.', true); return; }
  const localDevelopmentHost = ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname);
  if (!window.isSecureContext && !localDevelopmentHost) {
    showEventGeolocationMessage('Browser location requires HTTPS on this LAN address. Open http://localhost:8000 on this computer, configure HTTPS for LAN or phone access, or enter the coordinates manually.', true);
    return;
  }
  const button = $('#getEventLocation'); button.prop('disabled', true); showEventGeolocationMessage('Getting your current location...', false);
  navigator.geolocation.getCurrentPosition(position => { $('#eventLatitude').val(position.coords.latitude.toFixed(6)); $('#eventLongitude').val(position.coords.longitude.toFixed(6)); showEventGeolocationMessage('Current location loaded. Review the coordinates before saving.', false); button.prop('disabled', false); }, error => { const messages = { 1: 'Location permission was denied. Allow Location for this site in the browser settings, then try again.', 2: 'Your current location is unavailable. Check your device location settings and try again.', 3: 'Unable to determine your location. Check that location services are enabled, then try again.' }; showEventGeolocationMessage(messages[error.code] || 'Unable to get your current location.', true); button.prop('disabled', false); }, { enableHighAccuracy: false, timeout: 30000, maximumAge: 60000 });
}

function showEventGeolocationMessage(message, isError) { $('#eventGeolocationMessage').text(message).toggleClass('text-danger', isError).toggleClass('text-muted', !isError); if (isError && message) Swal.fire({ icon: 'warning', title: 'Geolocation', text: message }); }

function showEventError(error) { const errors = error?.responseJSON?.errors; const message = errors ? Object.values(errors).flat().join('\n') : (error?.responseJSON?.message || 'Something went wrong. Please try again later.'); Swal.fire({ icon: error?.status === 422 ? 'warning' : 'error', title: error?.status === 422 ? 'Validation Error' : 'Server Error', text: message }); }

function deleteEvent(id, title) { Swal.fire({ icon: 'warning', title: 'Delete Event?', html: `<div class="text-start"><div><strong>Event:</strong> ${escapeEventHtml(title || '-')}</div><div class="mt-2 text-muted">This action cannot be undone.</div></div>`, showCancelButton: true, confirmButtonText: 'Yes, delete', cancelButtonText: 'Cancel', reverseButtons: true }).then(result => { if (!result.isConfirmed) return; ajaxRequest({ method: 'POST', url: window.eventRoutes.delete, data: { id }, successCallback: response => { if (response.success) { Swal.fire({ icon: 'success', title: 'Deleted!', text: response.message, timer: 2000, showConfirmButton: false }); loadEvents(); } }, errorCallback: showEventError }); }); }

window.openEventModal = openEventModal;
window.deleteEvent = deleteEvent;

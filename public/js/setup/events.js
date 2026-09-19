let eventTable;
let eventMap = null;
let eventMarker = null;
let eventCircle = null;
let eventPolygon = null;
let eventDrawnItems = null;
let eventDrawControl = null;
let eventBoundaryDrawHandler = null;
let eventBoundaryEditHandler = null;
let eventPolygonCoordinates = [];
let eventGeofenceActive = false;
let eventLocationSearchTimer = null;
let eventLocationSearchAbortController = null;

const EVENT_DEFAULT_MAP_CENTER = [12.8797, 121.7740];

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
  $('#eventDrawPolygon').on('click', toggleBoundaryEditing);
  $('#eventClearPolygon').on('click', clearEventPolygon);
  $('#eventForm').on('submit', saveEvent);
  $('#eventModal').on('shown.bs.modal', function () {
    initializeEventMap();
    window.setTimeout(() => eventMap?.invalidateSize(), 100);
  });

  $('#eventLatitude, #eventLongitude').on('input change', function () {
    eventGeofenceActive = true;
    syncMapFromCoordinates();
  });
  $('#eventGeofenceRadius, #eventGeofenceUnit, #eventGeofenceShape').on('input change', function () {
    eventGeofenceActive = true;
    if (this.id === 'eventGeofenceShape' && ['square', 'rectangle'].includes($(this).val())) {
      normalizeEventBoundaryCoordinates();
      applyEventBoundaryCoordinates();
    }
    renderEventGeofence();
  });
  $('#eventLocationSearch').on('input', scheduleEventLocationSearch).on('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      $('#eventLocationResults .list-group-item').first().trigger('click');
    }
  });
  $(document).on('click', function (e) {
    if (!$(e.target).closest('#eventLocationSearch, #eventLocationResults').length) hideEventLocationResults();
  });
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

  eventPolygonCoordinates = normalizePolygon(event?.geofence_polygon);
  eventGeofenceActive = Boolean(event?.geofence_shape || event?.geofence_radius || eventPolygonCoordinates.length);
  $('#eventGeofenceRadius').val(event?.geofence_radius ?? 100);
  $('#eventGeofenceUnit').val(event?.geofence_unit || 'meters');
  $('#eventGeofenceShape').val(event?.geofence_shape || 'circle');
  $('#eventGeofencePolygon').val(eventPolygonCoordinates.length ? JSON.stringify(eventPolygonCoordinates) : '');

  if (event) {
    $('#eventForm input[name="title"]').val(event.title || '');
    $('#eventForm textarea[name="description"]').val(event.description || '');
    $('#eventForm input[name="event_date"]').val(event.event_date || '');
    $('#eventForm input[name="event_time"]').val(String(event.event_time || '').slice(0, 5));
    $('#eventForm input[name="address"]').val(event.address || '');
    $('#eventLatitude').val(event.latitude ?? '');
    $('#eventLongitude').val(event.longitude ?? '');
  }

  clearEventMapLayers();
  showEventGeolocationMessage('', false);
  updatePolygonControls();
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

function initializeEventMap() {
  if (!window.L) {
    $('#eventLocationMap').text('The map could not be loaded. You can still enter coordinates manually.').addClass('d-flex align-items-center justify-content-center text-muted p-3');
    return;
  }

  if (!eventMap) {
    eventMap = L.map('eventLocationMap', { zoomControl: true }).setView(EVENT_DEFAULT_MAP_CENTER, 6);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(eventMap);
    eventDrawnItems = L.featureGroup().addTo(eventMap);
    eventDrawControl = new L.Control.Draw({
      position: 'topright',
      draw: { polyline: false, polygon: false, rectangle: false, circle: false, marker: false, circlemarker: false },
      edit: { featureGroup: eventDrawnItems, remove: true }
    });
    eventMap.on('click', e => {
      if (eventBoundaryDrawHandler?._enabled()) return;
      setEventMapLocation(e.latlng.lat, e.latlng.lng, true, true);
    });
    eventMap.on(L.Draw.Event.CREATED, handleBoundaryCreated);
    eventMap.on(L.Draw.Event.EDITED, handleBoundaryEdited);
    eventMap.on(L.Draw.Event.DELETED, handleBoundaryDeleted);
  }

  eventMap.invalidateSize();
  syncMapFromCoordinates(false, true);
  renderEventGeofence();
}

function syncMapFromCoordinates(activate = true, moveMap = false) {
  const coordinates = getEventCoordinates();
  if (!coordinates) {
    if ($('#eventLatitude').val() === '' && $('#eventLongitude').val() === '') {
      eventGeofenceActive = false;
      eventPolygonCoordinates = [];
      clearEventMapLayers();
      syncEventPolygonInput();
    }
    return;
  }
  setEventMapLocation(coordinates.latitude, coordinates.longitude, activate, moveMap);
}

function setEventMapLocation(latitude, longitude, activate = true, moveMap = true) {
  if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;
  if (activate) eventGeofenceActive = true;
  $('#eventLatitude').val(latitude.toFixed(7));
  $('#eventLongitude').val(longitude.toFixed(7));
  if (!eventMap) return;

  if (!eventMarker) {
    eventMarker = L.marker([latitude, longitude], { draggable: true }).addTo(eventMap);
    eventMarker.on('dragend', () => {
      const point = eventMarker.getLatLng();
      setEventMapLocation(point.lat, point.lng, true, false);
    });
  } else {
    eventMarker.setLatLng([latitude, longitude]);
  }
  if (moveMap) eventMap.setView([latitude, longitude], Math.max(eventMap.getZoom(), 16));
  renderEventGeofence();
}

function renderEventGeofence() {
  if (!eventMap) return;
  const coordinates = getEventCoordinates();
  const shape = $('#eventGeofenceShape').val() || 'circle';
  const radius = Number($('#eventGeofenceRadius').val());
  const unit = $('#eventGeofenceUnit').val() || 'meters';
  const radiusMeters = unit === 'kilometers' ? radius * 1000 : radius;

  if (eventCircle) {
    eventMap.removeLayer(eventCircle);
    eventCircle = null;
  }
  hidePolygonLayer();

  if (!coordinates || !eventGeofenceActive) {
    updatePolygonControls();
    syncEventPolygonInput();
    return;
  }

  if (shape === 'circle' && Number.isFinite(radiusMeters) && radiusMeters > 0) {
    eventCircle = L.circle([coordinates.latitude, coordinates.longitude], { radius: radiusMeters, color: '#0d6efd', weight: 2, fillColor: '#0d6efd', fillOpacity: 0.14 }).addTo(eventMap);
  } else if (shape !== 'circle') {
    ensurePolygonLayer();
  }

  updatePolygonControls();
  syncEventPolygonInput();
}

function ensurePolygonLayer() {
  if (!eventMap || eventPolygonCoordinates.length < 3) return;
  if (!eventPolygon) {
    eventPolygon = L.polygon(eventPolygonCoordinates, { color: '#0d6efd', weight: 2, fillColor: '#0d6efd', fillOpacity: 0.14 });
  } else if (['square', 'rectangle'].includes($('#eventGeofenceShape').val()) && typeof eventPolygon.setBounds === 'function') {
    eventPolygon.setBounds(eventBoundaryBounds(eventPolygonCoordinates));
  } else {
    eventPolygon.setLatLngs([eventPolygonCoordinates]);
  }
  if (!eventDrawnItems.hasLayer(eventPolygon)) eventDrawnItems.addLayer(eventPolygon);
}

function hidePolygonLayer() {
  if (!eventPolygon || !eventDrawnItems) return;
  if (eventDrawnItems.hasLayer(eventPolygon)) eventDrawnItems.removeLayer(eventPolygon);
}

function clearEventMapLayers() {
  if (eventCircle && eventMap) eventMap.removeLayer(eventCircle);
  if (eventMarker && eventMap) eventMap.removeLayer(eventMarker);
  if (eventPolygon && eventDrawnItems) eventDrawnItems.removeLayer(eventPolygon);
  eventCircle = null;
  eventMarker = null;
  eventPolygon = null;
  eventBoundaryDrawHandler?.disable();
  eventBoundaryEditHandler?.disable();
  eventBoundaryDrawHandler = null;
  eventBoundaryEditHandler = null;
  if (eventMap) eventMap.setView(EVENT_DEFAULT_MAP_CENTER, 6);
  updatePolygonControls();
}

function updatePolygonControls() {
  const shape = $('#eventGeofenceShape').val() || 'circle';
  const boundarySelected = shape !== 'circle';
  const label = shape.charAt(0).toUpperCase() + shape.slice(1);
  $('#eventDrawPolygon, #eventClearPolygon').toggleClass('d-none', !boundarySelected);
  $('#eventDrawPolygon').html(`<i class="fas fa-draw-polygon me-1"></i> ${eventPolygonCoordinates.length >= 3 ? `Edit ${label}` : `Draw ${label}`}`);
  $('#eventPolygonMessage').toggleClass('d-none', !boundarySelected);
  if (!eventMap || !eventDrawControl) return;
  if (boundarySelected && !eventDrawControl._map) eventMap.addControl(eventDrawControl);
  if (!boundarySelected && eventDrawControl._map) eventMap.removeControl(eventDrawControl);
}

function toggleBoundaryEditing() {
  if (!eventMap) return;
  const shape = $('#eventGeofenceShape').val() || 'circle';
  if (shape === 'circle') return;
  eventGeofenceActive = true;
  updatePolygonControls();

  if (eventPolygonCoordinates.length >= 3) {
    if (eventBoundaryEditHandler?._enabled()) {
      syncPolygonCoordinatesFromLayer();
      normalizeEventBoundaryCoordinates();
      applyEventBoundaryCoordinates();
      syncEventPolygonInput();
      eventBoundaryEditHandler.disable();
      eventBoundaryEditHandler = null;
      updatePolygonControls();
      return;
    }
    ensurePolygonLayer();
    eventBoundaryEditHandler = new L.EditToolbar.Edit(eventMap, { featureGroup: eventDrawnItems });
    eventBoundaryEditHandler.enable();
    $('#eventDrawPolygon').html(`<i class="fas fa-check me-1"></i> Finish ${shape.charAt(0).toUpperCase() + shape.slice(1)}`);
    return;
  }

  eventBoundaryDrawHandler?.disable();
  const drawOptions = { shapeOptions: { color: '#0d6efd', fillColor: '#0d6efd', fillOpacity: 0.14 } };
  eventBoundaryDrawHandler = shape === 'polygon'
    ? new L.Draw.Polygon(eventMap, { ...drawOptions, allowIntersection: false, showArea: true })
    : new L.Draw.Rectangle(eventMap, drawOptions);
  eventBoundaryDrawHandler.enable();
  $('#eventPolygonMessage').text(shape === 'polygon' ? 'Click points on the map and click the first point to finish the polygon.' : `Drag across the map to draw the ${shape}.`);
}

function handleBoundaryCreated(e) {
  if (!['polygon', 'rectangle'].includes(e.layerType)) return;
  eventGeofenceActive = true;
  if (eventPolygon && eventDrawnItems.hasLayer(eventPolygon)) eventDrawnItems.removeLayer(eventPolygon);
  eventPolygon = e.layer;
  eventDrawnItems.addLayer(eventPolygon);
  syncPolygonCoordinatesFromLayer();
  normalizeEventBoundaryCoordinates();
  applyEventBoundaryCoordinates();
  eventBoundaryDrawHandler = null;
  renderEventGeofence();
}

function handleBoundaryEdited() {
  syncPolygonCoordinatesFromLayer();
  normalizeEventBoundaryCoordinates();
  applyEventBoundaryCoordinates();
  syncEventPolygonInput();
}

function handleBoundaryDeleted() {
  eventPolygon = null;
  eventPolygonCoordinates = [];
  syncEventPolygonInput();
  $('#eventPolygonMessage').text('Boundary cleared. Draw a new boundary or choose Circle before saving.');
  updatePolygonControls();
}

function syncPolygonCoordinatesFromLayer() {
  if (!eventPolygon) return;
  const rings = eventPolygon.getLatLngs();
  const points = Array.isArray(rings[0]) ? rings[0] : rings;
  eventPolygonCoordinates = points.map(point => [Number(point.lat.toFixed(7)), Number(point.lng.toFixed(7))]);
}

function normalizeEventBoundaryCoordinates() {
  const shape = $('#eventGeofenceShape').val();
  if (shape === 'square') eventPolygonCoordinates = squareBoundaryCoordinates(eventPolygonCoordinates);
  if (shape === 'rectangle') eventPolygonCoordinates = rectangleBoundaryCoordinates(eventPolygonCoordinates);
}

function squareBoundaryCoordinates(points) {
  if (points.length < 3) return points;
  const lats = points.map(point => point[0]);
  const lngs = points.map(point => point[1]);
  const centerLat = (Math.min(...lats) + Math.max(...lats)) / 2;
  const centerLng = (Math.min(...lngs) + Math.max(...lngs)) / 2;
  const side = Math.max(Math.max(...lats) - Math.min(...lats), Math.max(...lngs) - Math.min(...lngs));
  const half = side / 2;
  return [[centerLat - half, centerLng - half], [centerLat - half, centerLng + half], [centerLat + half, centerLng + half], [centerLat + half, centerLng - half]];
}

function rectangleBoundaryCoordinates(points) {
  if (points.length < 3) return points;
  const lats = points.map(point => point[0]);
  const lngs = points.map(point => point[1]);
  const south = Math.min(...lats);
  const north = Math.max(...lats);
  const west = Math.min(...lngs);
  const east = Math.max(...lngs);
  return [[south, west], [south, east], [north, east], [north, west]];
}

function eventBoundaryBounds(points) {
  const lats = points.map(point => point[0]);
  const lngs = points.map(point => point[1]);
  return L.latLngBounds([Math.min(...lats), Math.min(...lngs)], [Math.max(...lats), Math.max(...lngs)]);
}

function applyEventBoundaryCoordinates() {
  if (!eventPolygon || eventPolygonCoordinates.length < 3) return;
  const shape = $('#eventGeofenceShape').val();
  if (['square', 'rectangle'].includes(shape) && typeof eventPolygon.setBounds === 'function') {
    eventPolygon.setBounds(eventBoundaryBounds(eventPolygonCoordinates));
  } else if (typeof eventPolygon.setLatLngs === 'function') {
    eventPolygon.setLatLngs([eventPolygonCoordinates]);
  }
}

function clearEventPolygon() {
  eventBoundaryEditHandler?.disable();
  eventBoundaryDrawHandler?.disable();
  eventBoundaryEditHandler = null;
  eventBoundaryDrawHandler = null;
  if (eventPolygon && eventDrawnItems?.hasLayer(eventPolygon)) eventDrawnItems.removeLayer(eventPolygon);
  eventPolygon = null;
  eventPolygonCoordinates = [];
  eventGeofenceActive = true;
  $('#eventGeofenceShape').val('circle');
  $('#eventPolygonMessage').text('Boundary cleared. The circle geofence is active.');
  renderEventGeofence();
}

function syncEventPolygonInput() {
  const shape = $('#eventGeofenceShape').val();
  $('#eventGeofencePolygon').val(shape !== 'circle' && eventPolygonCoordinates.length ? JSON.stringify(eventPolygonCoordinates) : '');
}

function normalizePolygon(polygon) {
  if (typeof polygon === 'string') {
    try { polygon = JSON.parse(polygon); } catch (_) { return []; }
  }
  if (!Array.isArray(polygon)) return [];
  return polygon.map(point => [Number(point?.[0]), Number(point?.[1])]).filter(point => Number.isFinite(point[0]) && Number.isFinite(point[1]));
}

function getEventCoordinates() {
  const latitude = Number($('#eventLatitude').val());
  const longitude = Number($('#eventLongitude').val());
  if (!Number.isFinite(latitude) || latitude < -90 || latitude > 90 || !Number.isFinite(longitude) || longitude < -180 || longitude > 180) return null;
  return { latitude, longitude };
}

function scheduleEventLocationSearch() {
  window.clearTimeout(eventLocationSearchTimer);
  const query = String($('#eventLocationSearch').val() || '').trim();
  if (query.length < 3) { hideEventLocationResults(); return; }
  eventLocationSearchTimer = window.setTimeout(() => searchEventLocation(query), 700);
}

async function searchEventLocation(query) {
  eventLocationSearchAbortController?.abort();
  eventLocationSearchAbortController = new AbortController();
  const params = new URLSearchParams({ format: 'jsonv2', q: query, limit: '5', addressdetails: '1' });
  try {
    const response = await fetch(`https://nominatim.openstreetmap.org/search?${params.toString()}`, { headers: { Accept: 'application/json' }, signal: eventLocationSearchAbortController.signal });
    if (!response.ok) throw new Error('Location search failed');
    renderEventLocationResults(await response.json());
  } catch (error) {
    if (error.name !== 'AbortError') showEventGeolocationMessage('Unable to search for that location. You can still click the map or enter coordinates.', true);
  }
}

function renderEventLocationResults(results) {
  const container = $('#eventLocationResults').empty();
  if (!results.length) {
    container.append($('<div class="list-group-item text-muted small">No matching locations found.</div>')).removeClass('d-none');
    return;
  }
  results.forEach(result => {
    const button = $('<button type="button" class="list-group-item list-group-item-action small">').text(result.display_name);
    button.on('click', () => {
      $('#eventLocationSearch').val(result.display_name);
      hideEventLocationResults();
      setEventMapLocation(Number(result.lat), Number(result.lon), true, true);
    });
    container.append(button);
  });
  container.removeClass('d-none');
}

function hideEventLocationResults() { $('#eventLocationResults').empty().addClass('d-none'); }

function saveEvent(e) {
  e.preventDefault();
  const form = new FormData(e.currentTarget);
  const data = Object.fromEntries(form.entries());
  data._token = data._token || $('meta[name="csrf-token"]').attr('content') || '';
  data.employee_ids = $('#eventEmployees').val() || [];
  syncEventGeofencePayload(data);
  const isUpdate = Boolean(data.id);
  if (!validateEventCoordinates(data)) return;
  ajaxRequest({
    method: isUpdate ? 'PUT' : 'POST', url: isUpdate ? window.eventRoutes.update : window.eventRoutes.create, data,
    successCallback: response => { if (response.success) { $('#eventModal').modal('hide'); Swal.fire({ icon: 'success', title: isUpdate ? 'Event Updated!' : 'Event Saved!', text: response.message, timer: 2000, showConfirmButton: false }); loadEvents(); } },
    errorCallback: error => showEventError(error)
  });
}

function syncEventGeofencePayload(data) {
  const coordinates = getEventCoordinates();
  if (!coordinates || !eventGeofenceActive) {
    data.geofence_radius = '';
    data.geofence_unit = '';
    data.geofence_shape = '';
    data.geofence_polygon = '';
    return;
  }
  data.geofence_radius = $('#eventGeofenceRadius').val();
  data.geofence_unit = $('#eventGeofenceUnit').val();
  data.geofence_shape = $('#eventGeofenceShape').val();
  data.geofence_polygon = data.geofence_shape !== 'circle' ? JSON.stringify(eventPolygonCoordinates) : '';
}

function validateEventCoordinates(data) {
  const latitude = data.latitude === '' ? null : Number(data.latitude);
  const longitude = data.longitude === '' ? null : Number(data.longitude);
  if ((latitude === null) !== (longitude === null)) { showEventGeolocationMessage('Latitude and longitude must be provided together.', true); return false; }
  if (latitude !== null && (!Number.isFinite(latitude) || latitude < -90 || latitude > 90)) { showEventGeolocationMessage('Latitude must be between -90 and 90.', true); $('#eventLatitude').trigger('focus'); return false; }
  if (longitude !== null && (!Number.isFinite(longitude) || longitude < -180 || longitude > 180)) { showEventGeolocationMessage('Longitude must be between -180 and 180.', true); $('#eventLongitude').trigger('focus'); return false; }
  if (eventGeofenceActive) {
    if (latitude === null || longitude === null) { showEventGeolocationMessage('Set a location before saving the geofence.', true); return false; }
    const radius = Number(data.geofence_radius);
    if (!Number.isFinite(radius) || radius <= 0) { showEventGeolocationMessage('Range must be greater than 0.', true); $('#eventGeofenceRadius').trigger('focus'); return false; }
    if (!['meters', 'kilometers'].includes(data.geofence_unit)) { showEventGeolocationMessage('Select a valid range unit.', true); return false; }
    if (!['circle', 'polygon', 'square', 'rectangle'].includes(data.geofence_shape)) { showEventGeolocationMessage('Select a valid geofence shape.', true); return false; }
    if (data.geofence_shape !== 'circle' && !isValidEventPolygon(eventPolygonCoordinates)) { showEventGeolocationMessage('The selected boundary must have at least three distinct points that form a boundary.', true); return false; }
  }
  return true;
}

function isValidEventPolygon(points) {
  if (points.length < 3) return false;
  const unique = new Set(points.map(point => `${point[0].toFixed(7)}:${point[1].toFixed(7)}`));
  if (unique.size < 3) return false;
  let area = 0;
  for (let i = 0, j = points.length - 1; i < points.length; j = i++) area += (points[j][1] * points[i][0]) - (points[i][1] * points[j][0]);
  return Math.abs(area) > 1e-12;
}

function getEventLocation() {
  if (!navigator.geolocation) { showEventGeolocationMessage('Geolocation is not supported by this browser.', true); return; }
  const localDevelopmentHost = ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname);
  if (!window.isSecureContext && !localDevelopmentHost) {
    showEventGeolocationMessage('Browser location requires HTTPS on this LAN address. Open http://localhost:8000 on this computer, configure HTTPS for LAN or phone access, or enter the coordinates manually.', true);
    return;
  }
  const button = $('#getEventLocation'); button.prop('disabled', true); showEventGeolocationMessage('Getting your current location...', false);
  navigator.geolocation.getCurrentPosition(position => { setEventMapLocation(position.coords.latitude, position.coords.longitude, true, true); showEventGeolocationMessage('Current location loaded. Review the pin and geofence before saving.', false); button.prop('disabled', false); }, error => { const messages = { 1: 'Location permission was denied. Allow Location for this site in the browser settings, then try again.', 2: 'Your current location is unavailable. Check your device location settings and try again.', 3: 'Unable to determine your location. Check that location services are enabled, then try again.' }; showEventGeolocationMessage(messages[error.code] || 'Unable to get your current location.', true); button.prop('disabled', false); }, { enableHighAccuracy: false, timeout: 30000, maximumAge: 60000 });
}

function showEventGeolocationMessage(message, isError) { $('#eventGeolocationMessage').text(message).toggleClass('text-danger', isError).toggleClass('text-muted', !isError); if (isError && message) Swal.fire({ icon: 'warning', title: 'Geolocation', text: message }); }

function showEventError(error) { const errors = error?.responseJSON?.errors; const message = errors ? Object.values(errors).flat().join('\n') : (error?.responseJSON?.message || 'Something went wrong. Please try again later.'); Swal.fire({ icon: error?.status === 422 ? 'warning' : 'error', title: error?.status === 422 ? 'Validation Error' : 'Server Error', text: message }); }

function deleteEvent(id, title) { Swal.fire({ icon: 'warning', title: 'Delete Event?', html: `<div class="text-start"><div><strong>Event:</strong> ${escapeEventHtml(title || '-')}</div><div class="mt-2 text-muted">This action cannot be undone.</div></div>`, showCancelButton: true, confirmButtonText: 'Yes, delete', cancelButtonText: 'Cancel', reverseButtons: true }).then(result => { if (!result.isConfirmed) return; ajaxRequest({ method: 'POST', url: window.eventRoutes.delete, data: { id }, successCallback: response => { if (response.success) { Swal.fire({ icon: 'success', title: 'Deleted!', text: response.message, timer: 2000, showConfirmButton: false }); loadEvents(); } }, errorCallback: showEventError }); }); }

window.openEventModal = openEventModal;
window.deleteEvent = deleteEvent;

let eventTable;
let eventMap = null;
let eventMarker = null;
let eventCircle = null;
let eventPolygon = null;
let eventDrawnItems = null;
let eventDrawControl = null;
let eventBoundaryDrawHandler = null;
let eventBoundaryEditHandler = null;
let eventMapTileLayer = null;
let eventMapTileLayerIndex = 0;
let eventMapTileLoadTimer = null;
let eventMapTileLoaded = false;
let eventPolygonCoordinates = [];
let eventGeofenceActive = false;
let eventBoundaryIsCustom = false;
let eventIgnoreNextMapClick = false;
let eventLocationSearchTimer = null;
let eventLocationSearchAbortController = null;
let eventLocationReverseAbortController = null;
let eventLocationReverseTimer = null;
let eventSelectedEmployeeIds = new Set();

const EVENT_DEFAULT_MAP_CENTER = [12.8797, 121.7740];
const EVENT_EXISTING_LOCATION_ZOOM = 12;
const EVENT_MAPBOX_ACCESS_TOKEN = String(window.eventMapConfig?.mapboxAccessToken || '').trim();
const EVENT_MAPBOX_IS_PUBLIC_TOKEN = EVENT_MAPBOX_ACCESS_TOKEN.startsWith('pk.');
const EVENT_MAPBOX_STYLE = 'mapbox/streets-v12';
const EVENT_MAP_TILE_LAYERS = [
  ...(EVENT_MAPBOX_IS_PUBLIC_TOKEN ? [{
    url: 'https://api.mapbox.com/styles/v1/' + EVENT_MAPBOX_STYLE + '/tiles/512/{z}/{x}/{y}?access_token=' + encodeURIComponent(EVENT_MAPBOX_ACCESS_TOKEN),
    tileSize: 512,
    zoomOffset: -1,
    maxZoom: 22,
    attribution: '&copy; <a href="https://www.mapbox.com/about/maps/">Mapbox</a> &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
  }] : []),
  {
    url: 'https://tile.openstreetmap.de/{z}/{x}/{y}.png',
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  },
  {
    url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  },
  {
    url: 'https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png',
    maxZoom: 20,
    subdomains: ['a', 'b', 'c'],
    attribution: '&copy; OpenStreetMap contributors, tiles &copy; OSM France HOT'
  }
];
const EVENT_GEOFENCE_STYLE = {
  color: '#0d6efd',
  weight: 2,
  fillColor: '#0d6efd',
  fillOpacity: 0.14
};

function createEventSquareDrawHandler(map, options = {}) {
  const SquareDrawHandler = L.Handler.extend({
    initialize(targetMap, handlerOptions = {}) {
      L.Handler.prototype.initialize.call(this, targetMap);
      L.setOptions(this, handlerOptions);
    },

    addHooks() {
      this._startPoint = null;
      this._preview = null;
      this._mapWasDragging = Boolean(this._map.dragging?.enabled());
      this._map.getContainer().classList.add('event-geofence-drawing');
      if (this._mapWasDragging) this._map.dragging.disable();

      L.DomEvent.on(this._map.getContainer(), 'mousedown touchstart', this._onMouseDown, this);
      L.DomEvent.on(document, 'mousemove touchmove', this._onMouseMove, this);
      L.DomEvent.on(document, 'mouseup touchend touchcancel', this._onMouseUp, this);
    },

    removeHooks() {
      L.DomEvent.off(this._map.getContainer(), 'mousedown touchstart', this._onMouseDown, this);
      L.DomEvent.off(document, 'mousemove touchmove', this._onMouseMove, this);
      L.DomEvent.off(document, 'mouseup touchend touchcancel', this._onMouseUp, this);
      this._map.getContainer().classList.remove('event-geofence-drawing');
      if (this._mapWasDragging && this._map.dragging) this._map.dragging.enable();

      if (this._preview && this._map.hasLayer(this._preview)) this._map.removeLayer(this._preview);
      this._preview = null;
      this._startPoint = null;
    },

    _eventPoint(event) {
      const source = event.touches?.[0] || event.changedTouches?.[0] || event;
      return this._map.mouseEventToContainerPoint(source);
    },

    _onMouseDown(event) {
      if (event.type === 'mousedown' && event.button !== 0) return;
      L.DomEvent.stop(event);
      this._startPoint = this._eventPoint(event);
      this._preview = L.rectangle(
        squareBoundsFromContainerPoints(this._map, this._startPoint, this._startPoint),
        this.options.shapeOptions || {}
      ).addTo(this._map);
    },

    _onMouseMove(event) {
      if (!this._startPoint) return;
      L.DomEvent.stop(event);
      const currentPoint = this._eventPoint(event);
      this._preview.setBounds(squareBoundsFromContainerPoints(this._map, this._startPoint, currentPoint));
    },

    _onMouseUp(event) {
      if (!this._startPoint) return;
      L.DomEvent.stop(event);
      const currentPoint = this._eventPoint(event);
      const bounds = squareBoundsFromContainerPoints(this._map, this._startPoint, currentPoint);
      const side = Math.max(Math.abs(currentPoint.x - this._startPoint.x), Math.abs(currentPoint.y - this._startPoint.y));

      if (side < 2) {
        this.disable();
        return;
      }

      this._preview.setBounds(bounds);
      const layer = this._preview;
      this._preview = null;
      this._startPoint = null;
      eventIgnoreNextMapClick = true;
      window.setTimeout(() => { eventIgnoreNextMapClick = false; }, 0);
      this.disable();

      if (window.L.Draw?.Event) {
        this._map.fire(L.Draw.Event.CREATED, { layerType: 'rectangle', layer });
      } else {
        handleBoundaryCreated({ layerType: 'rectangle', layer });
      }
    }
  });

  return new SquareDrawHandler(map, options);
}

$(function () {
  eventTable = $('#eventTable').DataTable({
    processing: true, paging: true, searching: true, ordering: false, lengthChange: true,
    dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
    pageLength: 10,
    columnDefs: [{ targets: 6, orderable: false, searchable: false, className: 'text-end' }]
  });

  loadEvents();
  $('#eventSearch').on('keyup', function () { eventTable.search(this.value).draw(); });
  $('#eventEmployeeSearch').on('input', renderEventEmployeeOptions);
  $('#eventEmployeeSelectVisible').on('click', selectVisibleEventEmployees);
  $('#eventEmployeeClear').on('click', clearEventEmployees);
  $('#getEventLocation').on('click', getEventLocation);
  $('#eventDrawPolygon').on('click', toggleBoundaryEditing);
  $('#eventClearPolygon').on('click', clearEventPolygon);
  $('#eventForm').on('submit', saveEvent);
  $('#eventModal').on('shown.bs.modal', function () {
    initializeEventMap();
    refreshEventMapSize();
  }).on('hidden.bs.modal', function () {
    eventLocationSearchAbortController?.abort();
    eventLocationReverseAbortController?.abort();
    window.clearTimeout(eventLocationSearchTimer);
    window.clearTimeout(eventLocationReverseTimer);
    hideEventLocationResults();
  });

  $('#eventLatitude, #eventLongitude').on('input change', function () {
    eventGeofenceActive = true;
    syncMapFromCoordinates();
  });
  $('#eventGeofenceRadius, #eventGeofenceUnit, #eventGeofenceShape').on('input change', function () {
    eventGeofenceActive = true;
    eventBoundaryDrawHandler?.disable();
    eventBoundaryEditHandler?.disable();
    eventBoundaryDrawHandler = null;
    eventBoundaryEditHandler = null;
    if (this.id === 'eventGeofenceShape') {
      const shape = $('#eventGeofenceShape').val() || 'circle';
      eventBoundaryIsCustom = shape === 'polygon' && eventPolygonCoordinates.length >= 3;
    } else if (['square', 'rectangle'].includes($('#eventGeofenceShape').val())) {
      eventBoundaryIsCustom = false;
    }
    updateGeofenceBoundary();
  });
  $('#eventLocationSearch').on('input', scheduleEventLocationSearch).on('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      $('#eventLocationResults .list-group-item').first().trigger('click');
    }
  });
  $(window).on('resize', refreshEventMapSize);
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
  $('#eventLocationSearch').val(event?.address || '');
  $('#eventEmployeeSearch').val('');
  populateEventEmployees(event?.assignments || []);
  $('#eventModalTitle').text(event ? 'Update Event' : 'Add Event');
  $('#eventModalSubmit').html(`<i class="fas fa-save me-1"></i> ${event ? 'Update Event' : 'Save Event'}`);

  eventPolygonCoordinates = normalizePolygon(event?.geofence_polygon);
  eventGeofenceActive = Boolean(event?.geofence_shape || event?.geofence_radius || eventPolygonCoordinates.length);
  eventBoundaryIsCustom = Boolean(event?.geofence_shape && event.geofence_shape !== 'circle' && eventPolygonCoordinates.length >= 3);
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
  eventSelectedEmployeeIds = new Set((assignments || []).map(a => String(a.employee_id)).filter(Boolean));

  // Keep an existing assignment visible even if the employee became inactive
  // after the employee list was loaded.
  const knownIds = new Set((window.eventEmployees || []).map(employee => String(employee.id)));
  (assignments || []).forEach(assignment => {
    const id = String(assignment.employee_id || '');
    if (!id || knownIds.has(id)) return;
    window.eventEmployees = window.eventEmployees || [];
    window.eventEmployees.push({
      id: assignment.employee_id,
      ecode: assignment.employee_code || '',
      fname: assignment.employee_name || '',
      mname: '',
      lname: '',
    });
    knownIds.add(id);
  });

  renderEventEmployeeOptions();
}

function eventEmployeeName(employee) {
  return [employee.fname, employee.mname, employee.lname]
    .filter(Boolean)
    .join(' ')
    .trim() || employee.ecode || `Employee ${employee.id}`;
}

function filteredEventEmployees() {
  const query = String($('#eventEmployeeSearch').val() || '').trim().toLowerCase();
  return (window.eventEmployees || []).filter(employee => {
    if (!query) return true;
    return eventEmployeeName(employee).toLowerCase().includes(query)
      || String(employee.ecode || '').toLowerCase().includes(query);
  });
}

function syncEventEmployeeSelect() {
  const select = $('#eventEmployees').empty();
  const selectedIds = Array.from(eventSelectedEmployeeIds);
  (window.eventEmployees || []).forEach(employee => {
    const id = String(employee.id);
    if (!eventSelectedEmployeeIds.has(id)) return;
    select.append($('<option>').val(id).text(eventEmployeeName(employee)).prop('selected', true));
  });
  $('#eventEmployeeSelectedCount').text(`${selectedIds.length} employee${selectedIds.length === 1 ? '' : 's'} selected`);
}

function renderEventEmployeeOptions() {
  const container = $('#eventEmployeeOptions').empty();
  const employees = filteredEventEmployees();
  if (!employees.length) {
    container.append($('<div class="p-3 small text-muted">No matching employees.</div>'));
    syncEventEmployeeSelect();
    return;
  }

  employees.forEach(employee => {
    const id = String(employee.id);
    const checkbox = $('<input>', {
      type: 'checkbox',
      class: 'form-check-input mt-1 me-2',
      value: id,
    }).prop('checked', eventSelectedEmployeeIds.has(id));
    checkbox.on('change', function () {
      if (this.checked) eventSelectedEmployeeIds.add(id);
      else eventSelectedEmployeeIds.delete(id);
      syncEventEmployeeSelect();
    });

    const text = $('<span class="d-flex flex-column"></span>')
      .append($('<span>').text(eventEmployeeName(employee)))
      .append($('<span class="event-employee-code"></span>').text(employee.ecode || 'No employee code'));
    container.append(
      $('<label class="event-employee-option d-flex gap-1 align-items-start p-2 border-bottom"></label>')
        .append(checkbox)
        .append(text),
    );
  });
  syncEventEmployeeSelect();
}

function selectVisibleEventEmployees() {
  filteredEventEmployees().forEach(employee => eventSelectedEmployeeIds.add(String(employee.id)));
  renderEventEmployeeOptions();
}

function clearEventEmployees() {
  eventSelectedEmployeeIds.clear();
  renderEventEmployeeOptions();
}

function initializeEventMap() {
  if (!window.L) {
    $('#eventLocationMap').text('The map could not be loaded. You can still enter coordinates manually.').addClass('d-flex align-items-center justify-content-center text-muted p-3');
    return;
  }

  const eventDrawAvailable = Boolean(window.L.Control?.Draw && window.L.Draw?.Event);

  if (!eventMap) {
    eventMap = L.map('eventLocationMap', { zoomControl: true }).setView(EVENT_DEFAULT_MAP_CENTER, 6);
    addEventMapTileLayer();
    eventDrawnItems = L.featureGroup().addTo(eventMap);
    if (eventDrawAvailable) {
      eventDrawControl = new L.Control.Draw({
        position: 'topright',
        draw: { polyline: false, polygon: false, rectangle: false, circle: false, marker: false, circlemarker: false },
        edit: { featureGroup: eventDrawnItems, remove: true }
      });
    } else {
      $('#eventDrawPolygon, #eventClearPolygon').prop('disabled', true).attr('title', 'Boundary tools are unavailable because the drawing library did not load.');
    }
    eventMap.on('click', e => {
      if (eventIgnoreNextMapClick) {
        eventIgnoreNextMapClick = false;
        return;
      }
      if (eventBoundaryDrawHandler?._enabled()) return;
      setEventMapLocation(e.latlng.lat, e.latlng.lng, true, true, true);
    });
    if (eventDrawAvailable) {
      eventMap.on(L.Draw.Event.CREATED, handleBoundaryCreated);
      eventMap.on(L.Draw.Event.EDITED, handleBoundaryEdited);
      eventMap.on(L.Draw.Event.DELETED, handleBoundaryDeleted);
    }
  }

  if (!eventMapTileLayer) {
    if (eventMapTileLayerIndex >= EVENT_MAP_TILE_LAYERS.length) eventMapTileLayerIndex = 0;
    addEventMapTileLayer();
  }

  eventMap.invalidateSize();
  syncMapFromCoordinates(false, true);
  updateGeofenceBoundary();
}

function refreshEventMapSize() {
  if (!eventMap) return;
  [0, 100, 300].forEach(delay => window.setTimeout(() => eventMap?.invalidateSize({ pan: false }), delay));
}

function syncMapFromCoordinates(activate = true, moveMap = false) {
  const coordinates = getEventCoordinates();
  if (!coordinates) {
    if ($('#eventLatitude').val() === '' && $('#eventLongitude').val() === '') {
      eventGeofenceActive = false;
      eventPolygonCoordinates = [];
      eventBoundaryIsCustom = false;
      clearEventMapLayers();
      syncEventPolygonInput();
    }
    return;
  }
  setEventMapLocation(coordinates.latitude, coordinates.longitude, activate, moveMap, false, EVENT_EXISTING_LOCATION_ZOOM);
}

function setEventMapLocation(latitude, longitude, activate = true, moveMap = true, reverseGeocode = true, targetZoom = null) {
  if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) return;
  if (activate) {
    eventGeofenceActive = true;
    eventBoundaryIsCustom = false;
  }
  $('#eventLatitude').val(latitude.toFixed(7));
  $('#eventLongitude').val(longitude.toFixed(7));
  if (!eventMap) return;

  if (!eventMarker) {
    eventMarker = L.marker([latitude, longitude], { draggable: true }).addTo(eventMap);
    eventMarker.on('dragend', () => {
      const point = eventMarker.getLatLng();
      setEventMapLocation(point.lat, point.lng, true, false, true);
    });
  } else {
    eventMarker.setLatLng([latitude, longitude]);
  }
  if (moveMap) {
    const zoom = Number.isFinite(targetZoom) ? targetZoom : Math.max(eventMap.getZoom(), 16);
    eventMap.setView([latitude, longitude], zoom);
  }
  if (reverseGeocode) scheduleEventReverseGeocode(latitude, longitude);
  updateGeofenceBoundary();
}

function updateGeofenceBoundary() {
  if (!eventMap) return;

  removeEventBoundaryLayers();

  const shape = $('#eventGeofenceShape').val() || 'circle';
  const center = getEventGeofenceCenter();
  const rangeMeters = getEventRangeMeters();

  if (!eventGeofenceActive || !center || !rangeMeters) {
    if (shape !== 'circle' && !eventBoundaryIsCustom) eventPolygonCoordinates = [];
    updatePolygonControls();
    syncEventPolygonInput();
    return;
  }

  if (shape === 'circle') {
    eventPolygonCoordinates = [];
    eventCircle = L.circle(center, { ...EVENT_GEOFENCE_STYLE, radius: rangeMeters }).addTo(eventMap);
  } else if (shape === 'square' || shape === 'rectangle') {
    let bounds;
    if (eventBoundaryIsCustom && eventPolygonCoordinates.length >= 4) {
      bounds = eventBoundaryBounds(eventPolygonCoordinates);
    } else {
      // Range is the distance from the event marker to each edge. A rectangle
      // uses the existing single-range UI as 2 x range wide by range high.
      const halfWidth = rangeMeters;
      const halfHeight = shape === 'square' ? rangeMeters : rangeMeters / 2;
      bounds = eventMeterBounds(eventMap, center, halfWidth, halfHeight);
      eventPolygonCoordinates = boundaryCoordinatesFromBounds(bounds);
    }
    eventPolygon = L.rectangle(bounds, EVENT_GEOFENCE_STYLE);
    eventDrawnItems.addLayer(eventPolygon);
  } else if (shape === 'polygon' && eventPolygonCoordinates.length >= 3) {
    eventPolygon = L.polygon(eventPolygonCoordinates, EVENT_GEOFENCE_STYLE);
    eventDrawnItems.addLayer(eventPolygon);
  } else {
    eventPolygonCoordinates = [];
  }

  updatePolygonControls();
  syncEventPolygonInput();
}

// Kept as a compatibility alias for the existing map/drawing callbacks.
function renderEventGeofence() {
  updateGeofenceBoundary();
}

function removeEventBoundaryLayers() {
  if (eventCircle && eventMap?.hasLayer(eventCircle)) eventMap.removeLayer(eventCircle);
  if (eventPolygon && eventDrawnItems?.hasLayer(eventPolygon)) eventDrawnItems.removeLayer(eventPolygon);
  else if (eventPolygon && eventMap?.hasLayer(eventPolygon)) eventMap.removeLayer(eventPolygon);
  eventCircle = null;
  eventPolygon = null;
}

function getEventGeofenceCenter() {
  if (eventMarker) return eventMarker.getLatLng();
  const coordinates = getEventCoordinates();
  return coordinates ? L.latLng(coordinates.latitude, coordinates.longitude) : null;
}

function getEventRangeMeters() {
  const value = Number($('#eventGeofenceRadius').val());
  if (!Number.isFinite(value) || value <= 0) return null;

  switch ($('#eventGeofenceUnit').val() || 'meters') {
    case 'kilometers': return value * 1000;
    case 'feet': return value * 0.3048;
    case 'miles': return value * 1609.344;
    default: return value;
  }
}

function eventMeterBounds(map, center, halfWidthMeters, halfHeightMeters) {
  const zoom = map.getZoom();
  const centerPoint = map.project(center, zoom);
  const latitudeRadians = center.lat * Math.PI / 180;
  const metersPerPixel = 40075016.686 * Math.max(Math.cos(latitudeRadians), 0.000001) / (256 * Math.pow(2, zoom));
  const halfWidthPixels = halfWidthMeters / metersPerPixel;
  const halfHeightPixels = halfHeightMeters / metersPerPixel;
  const southwest = map.unproject([centerPoint.x - halfWidthPixels, centerPoint.y + halfHeightPixels], zoom);
  const northeast = map.unproject([centerPoint.x + halfWidthPixels, centerPoint.y - halfHeightPixels], zoom);
  return L.latLngBounds(southwest, northeast);
}

function ensurePolygonLayer() {
  if (!eventMap || eventPolygonCoordinates.length < 3) return;
  const shape = $('#eventGeofenceShape').val() || 'circle';
  const isRectangular = ['square', 'rectangle'].includes(shape);
  const isRectangleLayer = eventPolygon instanceof L.Rectangle;

  if (!eventPolygon || isRectangular !== isRectangleLayer) {
    if (eventPolygon && eventDrawnItems?.hasLayer(eventPolygon)) eventDrawnItems.removeLayer(eventPolygon);
    eventPolygon = isRectangular
      ? L.rectangle(eventBoundaryBounds(eventPolygonCoordinates), { color: '#0d6efd', weight: 2, fillColor: '#0d6efd', fillOpacity: 0.14 })
      : L.polygon(eventPolygonCoordinates, { color: '#0d6efd', weight: 2, fillColor: '#0d6efd', fillOpacity: 0.14 });
  } else if (isRectangular) {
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
  eventIgnoreNextMapClick = false;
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

  if (shape !== 'square' && (!window.L.Draw || !eventDrawControl)) {
    showEventGeolocationMessage('Boundary drawing is unavailable because the drawing library did not load.', true);
    return;
  }

  if (eventPolygonCoordinates.length >= 3) {
    if (!window.L.Draw || !eventDrawControl) {
      showEventGeolocationMessage('Boundary editing is unavailable because the drawing library did not load.', true);
      return;
    }
    if (eventBoundaryEditHandler?._enabled()) {
      syncPolygonCoordinatesFromLayer();
      normalizeEventBoundaryCoordinates();
      eventBoundaryIsCustom = true;
      applyEventBoundaryCoordinates();
      syncEventPolygonInput();
      eventBoundaryEditHandler.disable();
      eventBoundaryEditHandler = null;
      updateGeofenceBoundary();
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
    : shape === 'square'
      ? createEventSquareDrawHandler(eventMap, drawOptions)
      : new L.Draw.Rectangle(eventMap, drawOptions);
  eventBoundaryDrawHandler.enable();
  $('#eventPolygonMessage').text(shape === 'polygon' ? 'Click points on the map and click the first point to finish the polygon.' : `Click and drag across the map to draw the ${shape}.`);
}

function handleBoundaryCreated(e) {
  if (!['polygon', 'rectangle'].includes(e.layerType)) return;
  eventGeofenceActive = true;
  if (eventPolygon && eventDrawnItems.hasLayer(eventPolygon)) eventDrawnItems.removeLayer(eventPolygon);
  eventPolygon = e.layer;
  eventDrawnItems.addLayer(eventPolygon);
  syncPolygonCoordinatesFromLayer();
  normalizeEventBoundaryCoordinates();
  eventBoundaryIsCustom = true;
  applyEventBoundaryCoordinates();
  eventBoundaryDrawHandler = null;
  const shape = $('#eventGeofenceShape').val() || 'polygon';
  $('#eventPolygonMessage').text(`${shape.charAt(0).toUpperCase() + shape.slice(1)} created. Click Edit to adjust the boundary.`);
  updateGeofenceBoundary();
}

function handleBoundaryEdited() {
  syncPolygonCoordinatesFromLayer();
  normalizeEventBoundaryCoordinates();
  eventBoundaryIsCustom = true;
  applyEventBoundaryCoordinates();
  syncEventPolygonInput();
  updateGeofenceBoundary();
  const shape = $('#eventGeofenceShape').val() || 'polygon';
  $('#eventPolygonMessage').text(`${shape.charAt(0).toUpperCase() + shape.slice(1)} updated. Click Edit to adjust it again.`);
}

function handleBoundaryDeleted() {
  eventPolygon = null;
  eventPolygonCoordinates = [];
  eventBoundaryIsCustom = false;
  syncEventPolygonInput();
  $('#eventPolygonMessage').text('Boundary cleared. Draw a new boundary or choose Circle before saving.');
  updateGeofenceBoundary();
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
  const bounds = eventBoundaryBounds(points);

  if (eventMap) {
    const southwest = eventMap.latLngToContainerPoint(bounds.getSouthWest());
    const northeast = eventMap.latLngToContainerPoint(bounds.getNorthEast());
    const center = L.point((southwest.x + northeast.x) / 2, (southwest.y + northeast.y) / 2);
    const side = Math.max(Math.abs(northeast.x - southwest.x), Math.abs(northeast.y - southwest.y));
    const halfSide = side / 2;
    const squareSouthwest = eventMap.containerPointToLatLng([center.x - halfSide, center.y + halfSide]);
    const squareNortheast = eventMap.containerPointToLatLng([center.x + halfSide, center.y - halfSide]);
    return boundaryCoordinatesFromBounds(L.latLngBounds(squareSouthwest, squareNortheast));
  }

  const centerLat = (bounds.getSouth() + bounds.getNorth()) / 2;
  const centerLng = (bounds.getWest() + bounds.getEast()) / 2;
  const metersPerDegree = 111320;
  const widthMeters = Math.abs(bounds.getEast() - bounds.getWest()) * metersPerDegree * Math.max(Math.cos(centerLat * Math.PI / 180), 0.000001);
  const heightMeters = Math.abs(bounds.getNorth() - bounds.getSouth()) * metersPerDegree;
  const halfSide = Math.max(widthMeters, heightMeters) / 2;
  const halfLat = halfSide / metersPerDegree;
  const halfLng = halfSide / (metersPerDegree * Math.max(Math.cos(centerLat * Math.PI / 180), 0.000001));
  return [[centerLat - halfLat, centerLng - halfLng], [centerLat - halfLat, centerLng + halfLng], [centerLat + halfLat, centerLng + halfLng], [centerLat + halfLat, centerLng - halfLng]];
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

function boundaryCoordinatesFromBounds(bounds) {
  const southwest = bounds.getSouthWest();
  const northeast = bounds.getNorthEast();
  return [
    [Number(southwest.lat.toFixed(7)), Number(southwest.lng.toFixed(7))],
    [Number(southwest.lat.toFixed(7)), Number(northeast.lng.toFixed(7))],
    [Number(northeast.lat.toFixed(7)), Number(northeast.lng.toFixed(7))],
    [Number(northeast.lat.toFixed(7)), Number(southwest.lng.toFixed(7))]
  ];
}

function squareBoundsFromContainerPoints(map, startPoint, endPoint) {
  const deltaX = endPoint.x - startPoint.x;
  const deltaY = endPoint.y - startPoint.y;
  const side = Math.max(Math.abs(deltaX), Math.abs(deltaY));
  const corner = L.point(
    startPoint.x + (deltaX < 0 ? -side : side),
    startPoint.y + (deltaY < 0 ? -side : side)
  );
  return L.latLngBounds(map.containerPointToLatLng(startPoint), map.containerPointToLatLng(corner));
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
  eventBoundaryIsCustom = false;
  eventGeofenceActive = true;
  $('#eventGeofenceShape').val('circle');
  $('#eventPolygonMessage').text('Boundary cleared. The circle geofence is active.');
  updateGeofenceBoundary();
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
  const latitudeValue = String($('#eventLatitude').val() ?? '').trim();
  const longitudeValue = String($('#eventLongitude').val() ?? '').trim();
  if (latitudeValue === '' || longitudeValue === '') return null;

  const latitude = Number(latitudeValue);
  const longitude = Number(longitudeValue);
  if (!Number.isFinite(latitude) || latitude < -90 || latitude > 90 || !Number.isFinite(longitude) || longitude < -180 || longitude > 180) return null;
  return { latitude, longitude };
}

function addEventMapTileLayer() {
  if (!eventMap) return;
  const layer = EVENT_MAP_TILE_LAYERS[eventMapTileLayerIndex];
  if (!layer) {
    showEventMapStatus('Map tiles are unavailable. Check the browser connection and try again.', true);
    return;
  }

  const tileOptions = {
    maxZoom: layer.maxZoom,
    attribution: layer.attribution
  };
  if (layer.tileSize) tileOptions.tileSize = layer.tileSize;
  if (Number.isFinite(layer.zoomOffset)) tileOptions.zoomOffset = layer.zoomOffset;
  if (layer.subdomains) tileOptions.subdomains = layer.subdomains;
  eventMapTileLayer = L.tileLayer(layer.url, tileOptions).addTo(eventMap);
  eventMapTileLoaded = false;
  eventMapTileLayer.on('tileload', () => {
    eventMapTileLoaded = true;
    window.clearTimeout(eventMapTileLoadTimer);
    showEventMapStatus('', false);
  });
  eventMapTileLayer.on('tileerror', handleEventMapTileError);
  eventMapTileLoadTimer = window.setTimeout(() => {
    if (eventMapTileLayer && !eventMapTileLoaded) handleEventMapTileError();
  }, 8000);
}

function handleEventMapTileError(error) {
  if (!eventMapTileLayer) return;
  const failedTileUrl = error?.tile?.src || 'unknown tile URL';
  const safeTileUrl = failedTileUrl.replace(/([?&]access_token=)[^&]+/i, '$1[redacted]');
  console.warn('[Events map] tile failed to load:', safeTileUrl);
  if (eventMapTileLoaded) return;

  window.clearTimeout(eventMapTileLoadTimer);
  eventMapTileLayer.off('tileerror', handleEventMapTileError);
  eventMap.removeLayer(eventMapTileLayer);
  eventMapTileLayer = null;
  eventMapTileLayerIndex += 1;

  if (EVENT_MAP_TILE_LAYERS[eventMapTileLayerIndex]) {
    showEventMapStatus('The primary map source is unavailable. Loading a backup map source...', false);
    addEventMapTileLayer();
    return;
  }

  showEventMapStatus('Map tiles are unavailable. Check the browser connection and try again.', true);
}

function showEventMapStatus(message, isError = false) {
  const status = $('#eventMapStatus');
  status.text(message).toggleClass('d-none', !message).toggleClass('alert-danger', isError).toggleClass('alert-warning', !isError);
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
      $('#eventForm input[name="address"]').val(result.display_name);
      hideEventLocationResults();
      setEventMapLocation(Number(result.lat), Number(result.lon), true, true, false);
    });
    container.append(button);
  });
  container.removeClass('d-none');
}

function hideEventLocationResults() { $('#eventLocationResults').empty().addClass('d-none'); }

function scheduleEventReverseGeocode(latitude, longitude) {
  eventLocationReverseAbortController?.abort();
  window.clearTimeout(eventLocationReverseTimer);
  eventLocationReverseTimer = window.setTimeout(() => reverseGeocodeEventLocation(latitude, longitude), 350);
}

async function reverseGeocodeEventLocation(latitude, longitude) {
  eventLocationReverseAbortController?.abort();
  eventLocationReverseAbortController = new AbortController();
  const params = new URLSearchParams({ format: 'jsonv2', lat: latitude.toFixed(7), lon: longitude.toFixed(7), zoom: '18', addressdetails: '1' });
  try {
    const response = await fetch(`https://nominatim.openstreetmap.org/reverse?${params.toString()}`, { headers: { Accept: 'application/json' }, signal: eventLocationReverseAbortController.signal });
    if (!response.ok) throw new Error('Reverse geocoding failed');
    const result = await response.json();
    const current = getEventCoordinates();
    if (!current || Math.abs(current.latitude - latitude) > 0.0000001 || Math.abs(current.longitude - longitude) > 0.0000001) return;
    const displayName = String(result.display_name || '').trim();
    if (!displayName) return;
    $('#eventForm input[name="address"]').val(displayName);
    $('#eventLocationSearch').val(displayName);
    showEventGeolocationMessage('Location and readable address updated.', false);
  } catch (error) {
    if (error.name !== 'AbortError') showEventGeolocationMessage('Coordinates updated, but the readable address could not be found. You can enter the address manually.', false);
  }
}

function saveEvent(e) {
  e.preventDefault();
  const form = new FormData(e.currentTarget);
  const data = Object.fromEntries(form.entries());
  data._token = data._token || $('meta[name="csrf-token"]').attr('content') || '';
  data.employee_ids = Array.from(eventSelectedEmployeeIds);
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
    if (data.geofence_shape !== 'circle') {
      if (!isValidEventPolygon(eventPolygonCoordinates)) { showEventGeolocationMessage('The selected boundary must have at least three distinct points that form a boundary.', true); return false; }
      if (['square', 'rectangle'].includes(data.geofence_shape) && eventPolygonCoordinates.length !== 4) { showEventGeolocationMessage(`${data.geofence_shape.charAt(0).toUpperCase() + data.geofence_shape.slice(1)} geofences must have four boundary corners.`, true); return false; }
    }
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

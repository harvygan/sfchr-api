# Flutter Mobile API

Laravel serves these endpoints under `/api`. JSON is required. Private calls
require `Authorization: Bearer <token>` from `/api/login`; the server derives
employee identity from that token and rejects submitted identifiers belonging to
another employee.

| Method | Endpoint | Auth | Purpose |
|---|---|---|---|
| GET | `/api/health` | No | Liveness/database health check |
| GET | `/api/time/now` | No | Server time |
| POST | `/api/login` | No | Hash-verified employee login; returns an expiring persisted bearer token |
| POST | `/api/logout` | Bearer | Revoke the current token |
| POST | `/api/employee/profile` | Bearer | Current employee profile |
| POST | `/api/location/my` | Bearer | Current employee assigned branch |
| POST | `/api/register-device` | Bearer | Register a device for the current employee |
| POST | `/api/check-device` | Bearer | Check only the current employee's device |
| POST | `/api/unregister-device` | Bearer | Remove only the current employee's device |
| POST | `/api/device-biometrics` | Bearer | Update current employee device state |
| POST | `/api/device-fcm-token` | Bearer | Save an FCM token for the current employee device |
| POST | `/api/device-fcm-token/remove` | Bearer | Remove a matching current-device token |
| POST | `/api/attendance/today` | Bearer | Current employee DTR for a date |
| POST | `/api/attendance/latest` | Bearer | Current employee latest DTR |
| POST | `/api/attendance/record` | Bearer | Idempotent raw attendance ingestion; canonical DTR evaluation follows |
| POST | `/api/attendance/history-my` | Bearer | Current employee DTR history |
| POST | `/api/attendance/month-status` | Bearer | Current employee calendar status |
| POST | `/api/events/my` | Bearer | Events explicitly assigned to the current employee |
| POST | `/api/events/details` | Bearer | Assigned event details |
| POST | `/api/events/record` | Bearer | Attendance for an existing assignment only |
| GET | `/api/notifications/my` | Bearer | Current employee notifications |
| POST | `/api/notifications/read` | Bearer | Read current employee notification(s) |
| POST | `/api/attendance/history-all` | Back-office bearer + DTR permission | Organization-wide DTR history |
| POST | `/api/employees/status-today` | Back-office bearer + DTR permission | Organization-wide status |
| POST | `/api/overview/counts-today` | Back-office bearer + DTR permission | Organization-wide counts |

`/api/attendance/record` accepts `device_id`, `field`, `lat`, `lng`, optional
`accuracy`, and an optional client `idempotency_key`/`request_id`. Server time,
employee identity, assigned branch, and the DTR row are authoritative. The
endpoint writes raw punch evidence only; it does not create Leave Credit,
Salary allocations, Leave units, or payroll deductions. A retry with the same
employee and idempotency key returns the original response.

Coordinates are validated ranges and branch-distance evidence, not proof that a
device cannot spoof its location. Event attendance likewise requires an
existing employee assignment and uses server time and event coordinates.

## Firebase push notifications

Keep Firebase credentials outside source control under `storage/app/private`.
Never log FCM tokens or track `firebase-debug.log`. Queue notifications with the
normal worker and configure project credentials through environment variables.

## Local Flutter connection

Run Laravel on the intended development interface and configure the mobile
client with the API base URL. Apply the additive mobile token/idempotency
migrations in a disposable or approved environment before using private API
routes; never assume a generated login token is valid until it is persisted and
validated by the server.

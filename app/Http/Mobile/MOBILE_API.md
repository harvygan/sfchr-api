# Flutter Mobile API

The Flutter app keeps its legacy `/api/...` paths. Laravel loads `routes/api.php`, so these endpoints are served under the Laravel application URL with the normal `/api` prefix.

All request bodies are JSON. Successful responses use `{"ok":true,...}`; failures use `{"ok":false,"message":"..."}` with HTTP 400/401/403/404/422/500 as applicable.

| Method | Endpoint | Auth | Purpose |
|---|---|---|---|
| GET | `/api/health` | No | Connectivity/database health check |
| GET | `/api/time/now` | No | Server time |
| POST | `/api/login` | No | Compatibility login (`username`, `pin`) |
| POST | `/api/check-device` | No | Resolve registered device (`device_id`, optional `emid`) |
| POST | `/api/register-device` | No | Register employee device (`ecode`, `device_id`, optional platform/name) |
| POST | `/api/device-biometrics` | No | Save lockscreen/biometric state |
| POST | `/api/device-fcm-token` | No | Save FCM token for the registered device |
| POST | `/api/device-fcm-token/remove` | No | Remove only the current device's matching FCM token |
| POST | `/api/unregister-device` | No | Remove device |
| POST | `/api/employee/profile` | No | Employee profile by `emid` |
| POST | `/api/location/my` | No | Assigned branch/location |
| POST | `/api/location/register` | No | Legacy no-op compatibility response |
| POST | `/api/attendance/today` | No | DTR for employee/date |
| POST | `/api/attendance/latest` | No | Latest DTR |
| POST | `/api/attendance/record` | No | Record DTR field with GPS validation |
| POST | `/api/attendance/history-my` | No | Employee DTR history (`emid`, `fromDate`, `toDate`, `limit`) |
| POST | `/api/attendance/history-all` | No | DTR history for all employees |
| POST | `/api/employees/status-today` | No | Present/absent list |
| POST | `/api/overview/counts-today` | No | Present/absent/on-leave counts |
| POST | `/api/attendance/month-status` | No | Calendar status for `emid`, `year`, `month` |
| POST | `/api/events/my` | No | Events assigned to employee |
| POST | `/api/events/details` | No | Assigned event details (`event_id`) |
| POST | `/api/events/record` | No | Event attendance with date, open-state, time-window, and branch-radius checks |
| GET | `/api/notifications/my` | No | Employee notifications (`emid`/`ecode`, `unreadOnly`, `limit`) |
| POST | `/api/notifications/read` | No | Mark notification `id` or all for `emid` as read |

## Firebase push notifications

Configure the Laravel environment with a Firebase service-account JSON file stored outside the public directory:

```dotenv
FIREBASE_PROJECT_ID=dtrrec-947dd
FIREBASE_CREDENTIALS=storage/app/private/firebase/service-account.json
```

Place the service-account file at that path, keep it out of source control, and run a queue worker so event creation can dispatch notifications asynchronously:

```bash
php artisan queue:work --tries=3
```

On this Windows installation, use the compatible PHP executable for the worker as well:

```text
C:\php85\php.exe artisan queue:work --tries=3
```

After registering a device and placing the service-account file, test FCM independently of Event creation:

```text
C:\php85\php.exe artisan fcm:test --device-id=YOUR_DEVICE_ID
```

This development-only command prints the Firebase HTTP status and safe response metadata without printing the token.

The notification service uses Firebase Cloud Messaging HTTP v1, creates the employee's in-app notification record, targets assigned employees (or all active employees for a global event), and removes permanently invalid device tokens.

The current Flutter app authenticates its normal flow through device registration plus local device authentication, matching the old mobile server. Attendance calls do not send a bearer token. `/api/login` remains a compatibility endpoint for the unused legacy `AuthService`; it verifies the existing `muser` password hash but does not replace Laravel's session authentication.

## Local Flutter connection

Run Laravel so it listens beyond the loopback interface:

```text
php artisan serve --host=0.0.0.0 --port=8000
```

On Windows, this project requires PHP 8.3 or newer. If `php -v` reports an older runtime, invoke Artisan with the installed compatible PHP executable, for example:

```text
C:\php85\php.exe artisan serve --host=0.0.0.0 --port=8000
```

For an Android emulator, the Flutter app can reach the host computer at `10.0.2.2`. For a physical device, use the computer's LAN IPv4 address. The app also accepts an explicit override:

```text
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000
```

The `/api/health` endpoint must return HTTP 200 before Events and attendance requests can work. Run `php artisan migrate --force` after pulling the Events migrations, including `event_assignments`.

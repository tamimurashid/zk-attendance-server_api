# ZKTeco K40 Pro Attendance Server

Procedural PHP server for receiving attendance data from a ZKTeco K40 Pro device, saving it to MAMP MySQL, and exposing simple HTTP APIs that can be plugged into another system.

The server uses the ZKTeco HTTP/iClock flow:

- The device posts attendance, users, and fingerprint template data to `/iclock/cdata`.
- The device polls `/iclock/getrequest` for queued commands.
- The device posts command results to `/iclock/devicecmd`.
- Other systems can use `/device/register-user`, `/device/request-sync`, and `/db/...`.

## Current Setup

- Runtime: PHP
- Database: MAMP MySQL
- MySQL username: `root`
- MySQL password: ``
- MySQL socket: `/Applications/MAMP/tmp/mysql/mysql.sock`
- Database name: `zk_attendance`
- Server IP for the device: `192.168.1.17` // add any 
- Server port for the device: `80` // any port can be used 
- Device model/name: `K40 Pro` 
- Default device serial: `GED7261001013`

## Project Files

```text
index.php              Small bootstrap
config.php             App, MySQL, IP, serial, and timezone settings
database.php           Procedural MySQL connection and table creation
helpers.php            Shared JSON, text, date, and parser helpers
models.php             Procedural database save/list functions
zkteco.php             ZKTeco payload and command helpers
api.php                API endpoints for UI and external systems
device.php             K40 Pro /iclock endpoints
routes.php             URL router
templates/index.html   Browser helper UI
run_php.sh             Starts PHP server on port 80
run.sh                 Shortcut to run_php.sh
README_PHP.md          Short PHP notes
```

## Requirements

1. macOS with MAMP installed.
2. MAMP MySQL running.
3. MAMP MySQL root password set to `root`.
4. This project folder at:

```bash
/Users/talianroborics/Desktop/zk-attendance-server
```

You do not need to install another MySQL server. This project is configured to use MAMP MySQL.

## Configure MAMP

1. Open MAMP.
2. Start the servers.
3. Confirm MySQL is running.
4. Confirm the MySQL socket exists:

```bash
ls /Applications/MAMP/tmp/mysql/mysql.sock
```

The app creates the `zk_attendance` database and tables automatically when the PHP server starts.

## Configure the Server

Open `config.php` if you need to change IP, database, device serial, or timezone:

```php
define('APP_BASE_IP', '192.168.1.17');
define('MYSQL_USER', 'root');
define('MYSQL_PASSWORD', 'root');
define('MYSQL_DATABASE', 'zk_attendance');
define('DEFAULT_DEVICE_SERIAL', 'GED7261001013');
```

For the current K40 Pro setup, leave these values as they are.

## Run the Server

From the project folder:

```bash
cd /Users/talianroborics/Desktop/zk-attendance-server
./run_php.sh
```

The server listens on port `80`:

```text
http://127.0.0.1/
http://192.168.1.17/
```

Open the helper UI in the browser:

```text
http://127.0.0.1/
```

If port `80` is already used by another service, stop that service first, then run `./run_php.sh` again.

## Configure the K40 Pro

On the K40 Pro device, configure the HTTP server settings:

```text
Server IP:   192.168.1.17
Server Port: 80
```

The device should call:

```text
GET  /iclock/cdata
POST /iclock/cdata
GET  /iclock/getrequest
POST /iclock/devicecmd
```

Once configured, punch a fingerprint on the device. The attendance record should be saved in MySQL and visible in the browser helper UI.

## Database Tables

The server creates these tables automatically:

| Table | Purpose |
| --- | --- |
| `attendance` | Fingerprint punch records |
| `users` | User ID, name, privilege, card, group, and device serial |
| `fingerprint_templates` | Fingerprint template metadata and raw template data when pushed by device |
| `raw_device_pushes` | Raw body sent by the device for debugging |
| `device_commands` | Queued, sent, acknowledged, or failed commands |

## Web Helper UI

Open:

```text
http://127.0.0.1/
```

The UI lets you:

- View attendance rows.
- View users.
- View fingerprint template rows.
- View raw device pushes.
- View queued/sent/acknowledged device commands.
- Register a user by queueing a command for the K40 Pro.
- Request user/template sync from the device.

## API Base URL

For local browser/system use:

```text
http://127.0.0.1
```

For another machine on the same network:

```text
http://192.168.1.17
```

## API Status

```bash
curl http://127.0.0.1/api/status
```

Response:

```json
{
  "service": "ZKTeco Attendance Server",
  "status": "running",
  "runtime": "php"
}
```

## Read Database Data

Read attendance:

```bash
curl http://127.0.0.1/db/attendance
```

Read users:

```bash
curl http://127.0.0.1/db/users
```

Read fingerprint templates:

```bash
curl http://127.0.0.1/db/fingerprint_templates
```

Read raw device pushes:

```bash
curl http://127.0.0.1/db/raw_device_pushes
```

Read command tracking:

```bash
curl http://127.0.0.1/db/device_commands
```

Allowed `/db/<table>` values:

```text
attendance
users
fingerprint_templates
raw_device_pushes
device_commands
```

## Attendance API

Get attendance:

```bash
curl http://127.0.0.1/attendance
```

Get latest attendance:

```bash
curl http://127.0.0.1/attendance/latest
```

Add a manual test attendance record:

```bash
curl -X POST http://127.0.0.1/attendance \
  -H 'Content-Type: application/json' \
  --data '{
    "user_id": "21",
    "user_name": "Talian",
    "verify_type": "manual",
    "status": "0",
    "serial_number": "manual"
  }'
```

Clear attendance records:

```bash
curl -X DELETE http://127.0.0.1/attendance
```

Use delete carefully. It removes all rows from the `attendance` table.

## Register User API

This API queues a command in MySQL. The K40 Pro receives it the next time it polls `/iclock/getrequest`.

```bash
curl -X POST http://127.0.0.1/device/register-user \
  -H 'Content-Type: application/json' \
  --data '{
    "serial_number": "GED7261001013",
    "user_id": "36",
    "name": "New User",
    "privilege": "0",
    "password": "",
    "card": "",
    "group_id": "1"
  }'
```

Important fields:

| Field | Required | Description |
| --- | --- | --- |
| `user_id` | Yes | PIN/user ID on the device |
| `name` | No | Name shown/stored for the user |
| `serial_number` | No | Device serial. Defaults to `GED7261001013` |
| `privilege` | No | ZKTeco privilege value. Default is `0` |
| `password` | No | Optional device password |
| `card` | No | Optional card number |
| `group_id` | No | Default is `1` |

Example response:

```json
{
  "success": true,
  "message": "Queued device user registration command.",
  "serial_number": "GED7261001013",
  "commands": [
    "C:61925:DATA UPDATE USERINFO PIN=36\tName=New User\tPri=0..."
  ]
}
```

After registering, check command status:

```bash
curl http://127.0.0.1/device/commands
```

Statuses:

- `queued` - waiting for the device to poll.
- `sent` - sent to the device through `/iclock/getrequest`.
- `acknowledged` - device returned `Return=0`.
- `failed` - device returned an error code.

## Fingerprint Enrollment Note

The reliable command for this K40 Pro is user creation through:

```text
DATA UPDATE USERINFO
```

Some firmware versions do not accept remote fingerprint enrollment commands such as `ENROLL_FP`. If the device returns errors like `Return=6` or `Return=-1003`, create the user through the API first, then enroll the fingerprint on the K40 Pro screen for that user ID.

If the device later pushes fingerprint templates, they are saved in `fingerprint_templates`.

## Request Device Sync

Ask the device to send user and fingerprint template data:

```bash
curl -X POST http://127.0.0.1/device/request-sync \
  -H 'Content-Type: application/json' \
  --data '{"serial_number":"GED7261001013"}'
```

Then watch command status:

```bash
curl http://127.0.0.1/device/commands
```

And inspect raw pushes:

```bash
curl http://127.0.0.1/db/raw_device_pushes
```

## Device Endpoints

These are mainly for the K40 Pro. Other systems usually should not call them except for testing.

### Device Options

```bash
curl 'http://127.0.0.1/iclock/cdata?SN=GED7261001013&options=all'
```

### Device Command Poll

```bash
curl 'http://127.0.0.1/iclock/getrequest?SN=GED7261001013'
```

If a command is queued, the response will look like:

```text
C:61925:DATA UPDATE USERINFO PIN=36	Name=New User	Pri=0
```

If there is no command:

```text
OK
```

### Device Command Result

The K40 Pro posts command results here:

```text
POST /iclock/devicecmd?SN=GED7261001013
```

Example test:

```bash
curl -X POST 'http://127.0.0.1/iclock/devicecmd?SN=GED7261001013' \
  --data 'ID=61925&Return=0&CMD=DATA'
```

### Device Attendance Push

The K40 Pro posts attendance logs here:

```text
POST /iclock/cdata?SN=GED7261001013&table=ATTLOG
```

Example test:

```bash
curl -X POST 'http://127.0.0.1/iclock/cdata?SN=GED7261001013&table=ATTLOG' \
  --data $'21\t2026-05-29 09:00:00\t0\t1\t0'
```

## Typical Flow

1. Start MAMP MySQL.
2. Start this PHP server with `./run_php.sh`.
3. Open `http://127.0.0.1/`.
4. Configure K40 Pro server IP `192.168.1.17` and port `80`.
5. Punch fingerprint on the device.
6. Check `Attendance` in the UI or call `/db/attendance`.
7. To register a user, call `/device/register-user` or use the UI.
8. Wait for the device to poll `/iclock/getrequest`.
9. Check `/device/commands` for `acknowledged`.

## Troubleshooting

### Server does not start on port 80

Another service may already be using port `80`.

```bash
lsof -i :80
```

Stop the other service, then run:

```bash
./run_php.sh
```

### MySQL connection fails

Make sure MAMP is running and the socket exists:

```bash
ls /Applications/MAMP/tmp/mysql/mysql.sock
```

Also confirm credentials in `config.php`:

```php
define('MYSQL_USER', 'root');
define('MYSQL_PASSWORD', 'root');
```

### Device does not send data

Check the K40 Pro network settings:

```text
Server IP:   192.168.1.17
Server Port: 80
```

Then test from the Mac:

```bash
curl 'http://127.0.0.1/iclock/cdata?SN=TEST&options=all'
```

If local curl works but the device does not connect, check that the Mac and K40 Pro are on the same network and that no firewall is blocking port `80`.

### Register button queues but device does not receive command

Check:

```bash
curl http://127.0.0.1/device/commands
```

If status is `queued`, the device has not polled `/iclock/getrequest` yet.

If status is `sent`, the command was sent to the device but no result has been returned yet.

If status is `failed`, inspect `return_code`.

### Fingerprint template is missing

Creating a user and enrolling a fingerprint are separate actions on many ZKTeco devices. Register the user with the API, then enroll the fingerprint on the device screen using the same user ID. If the device pushes templates back to the server, they will appear in:

```bash
curl http://127.0.0.1/db/fingerprint_templates
```

## Stop the Server

In the terminal running the PHP server, press:

```text
Ctrl+C
```
# zk-attendance-server_api

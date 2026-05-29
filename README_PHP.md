# ZKTeco Attendance Server PHP

This is the PHP version of the attendance server. It uses MAMP MySQL with:

- Username: `root`
- Password: `root`
- Socket: `/Applications/MAMP/tmp/mysql/mysql.sock`
- Database: `zk_attendance`

## Run

```bash
cd /Users/talianroborics/Desktop/zk-attendance-server
./run_php.sh
```

The server listens on:

- Web console: `http://127.0.0.1/`
- Device server: `http://192.168.1.17/`
- K40 Pro port: `80`

## File Structure

- `index.php` - small bootstrap only
- `config.php` - app, device, and MAMP MySQL settings
- `database.php` - procedural MySQL connection, table setup, query helpers
- `helpers.php` - shared response and parser helpers
- `models.php` - procedural save/list functions for database records
- `zkteco.php` - ZKTeco command and payload helpers
- `api.php` - API endpoints for other systems and the web console
- `device.php` - K40 Pro `/iclock/*` endpoints
- `routes.php` - URL routing
- `templates/index.html` - simple web helper UI

## Main Routes

- `GET /` - Web console
- `GET /api/status` - Server status
- `GET /db/users` - Users
- `GET /db/attendance` - Attendance
- `GET /db/fingerprint_templates` - Fingerprint templates
- `POST /device/register-user` - Queue user registration command
- `GET /device/commands` - Command status tracking
- `GET /iclock/getrequest` - K40 Pro command polling endpoint
- `POST /iclock/cdata` - K40 Pro data push endpoint
- `POST /iclock/devicecmd` - K40 Pro command response endpoint

## Register User API

Other systems can create a user on the device by calling:

```bash
curl -X POST http://127.0.0.1/device/register-user \
  -H 'Content-Type: application/json' \
  --data '{"user_id":"36","name":"New User","serial_number":"GED7261001013"}'
```

The command is saved in MySQL first. The K40 Pro receives it when it calls
`/iclock/getrequest`, then sends the result back to `/iclock/devicecmd`.

# Employee & Shift Manager

A lightweight **PHP + MySQL** app for managing:
- Employee profiles
- Weekly shift schedules (calendar style)
- Attendance tracking
- Basic wage calculation

## Setup

1. Create DB and tables:

```bash
mysql -u root -p < schema.sql
```

2. Configure DB credentials via environment variables or edit `config.php`:

- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASS`

3. Run locally:

```bash
php -S 0.0.0.0:8000
```

Then open `http://localhost:8000`.

## Notes

- Mobile-first UI with responsive cards/tables.
- Wage calculation:
  - **Expected** = all scheduled shift hours × hourly wage
  - **Payable** = only `Present` shifts × hourly wage

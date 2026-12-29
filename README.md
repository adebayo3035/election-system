# Kingrem

PHP voting application scaffold.

## Structure

- `public/` - Web document root
- `app/` - Shared PHP backend code
- `database/` - SQL schema and seed files

Configure the web server document root to `public/`. The root `.htaccess`
blocks direct web access to `app/` and `database/`.
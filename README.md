# Inventory System

A simple inventory management system built with Laravel for small businesses.

## Features
- Add, edit, delete products
- Record every stock change (received, sold, damaged or lost, stock count) with who made it and when
- Dashboard with what to reorder and the latest stock changes
- One photo per product
- Search by name or SKU, and filter to what needs reordering
- Low stock alert (products at or below their reorder point are listed first and marked in red)
- Soft deletes — data never permanently lost
- Input validation and mass assignment protection
- Roles: `admin` (full access), `manager` (add and edit products), `staff` (view products and record stock changes, default for new sign-ups)

## Tech Stack
- Laravel 13
- PHP 8.4
- SQLite
- Blade templating

## Setup
```bash
git clone https://github.com/syahmiabdulhalim/Inventory-system
cd Inventory-system
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed # local only: creates admin test@example.com / password
php artisan db:seed --class=DemoSeeder # optional: sample shop, local only
php artisan storage:link
php artisan serve
```
# Inventory System

A simple inventory management system built with Laravel for small businesses.

## Features
- Add, edit, delete products
- Track stock quantities
- Low stock alert (products at or below their reorder point are listed first and marked in red)
- Soft deletes — data never permanently lost
- Input validation and mass assignment protection
- Roles: `admin` (full access), `manager` (add and edit products), `staff` (view only, default for new sign-ups)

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
php artisan serve
```
# ALPHACONNECT Billing System: Technologies & Setup Guide

This document lists the **technologies used**, **installation steps**, and **exact terminal commands** required to setup and run the application.

---

## 1. Technologies & Dependencies Used

| Category | Technology / Package | Version | Purpose |
| :--- | :--- | :--- | :--- |
| **Backend Language** | PHP | `8.2.33` | Application runtime |
| **Dependency Manager** | Composer | `2.9.2` | PHP package manager |
| **Frontend Runtime** | Node.js | `v25.6.1` | JavaScript execution environment |
| **Package Manager** | npm | `11.9.0` | Node.js package manager |
| **Database** | MySQL / MariaDB | `10.4.x` | Relational database storage (XAMPP) |
| **Backend Framework** | Laravel | `12.66.0` | Application framework |
| **Monolith Bridge** | Inertia.js (`inertia-laravel` & `@inertiajs/vue3`) | `v2.0` | Passes Laravel data directly as Vue props |
| **Frontend Framework** | Vue 3 | `^3.4.0` | Reactive user interface components |
| **Build Tool** | Vite | `^7.0.7` | Frontend asset compiler & dev server |
| **Starter Kit** | Laravel Breeze | `^2.4` | Authentication scaffolding |
| **Styling Engine** | Tailwind CSS & CSS Custom Properties | `^3.2.1` | Dynamic theme mode & brand palette engine |
| **Typography Suite** | Google Fonts (`Plus Jakarta Sans`, `Outfit`, `Space Grotesk`, `Inter`, `JetBrains Mono`, `Space Mono`, `Fira Code`) | `--` | Multi-font typography selector system |
| **Iconography** | Lucide Icons (`lucide-vue-next`) | `^1.0.0` | SVG icons for Vue components |
| **WebSockets Broadcaster** | `pusher/pusher-php-server` | `^7.3` | Server-side event broadcaster |
| **WebSocket Client** | `pusher-js` & `laravel-echo` | `^8.6` / `^2.4` | Real-time event listener |
| **Data Visualization** | Recharts & SVG Telemetry | `^3.10.1` | Analytics charts & telemetry metrics |

---

## 2. PHP Environment Setup Commands

### Step 1: Enable Required Extensions in `php.ini`
Uncomment the following extensions inside your active `php.ini`:
```ini
extension=openssl
extension=pdo_mysql
extension=mbstring
extension=curl
extension=fileinfo
extension=gd
extension=zip
```

### Step 2: Create MySQL Database
```powershell
# Create database using XAMPP MySQL CLI
c:\xammp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS alphaconnect;"
```

---

## 3. Project Installation Commands

### Step 1: Create Laravel Project
```powershell
cd c:\xammp\htdocs\laravel
composer create-project laravel/laravel alphaconnect
cd alphaconnect
```

### Step 2: Install Laravel Breeze (Inertia + Vue 3)
```powershell
composer require laravel/breeze --dev
php artisan breeze:install vue --dark --no-interaction
```

### Step 3: Install WebSockets, Icons & Visualization Packages
```powershell
# Backend Server Broadcaster
composer require pusher/pusher-php-server

# Frontend UI & Real-time Libraries
npm install lucide-vue-next pusher-js laravel-echo recharts
```

---

## 4. Database Migration & Seeding Commands

### Step 1: Configure Database Credentials in `.env`
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=alphaconnect
DB_USERNAME=root
DB_PASSWORD=

VITE_PUSHER_APP_KEY="alphaconnect-key"
VITE_PUSHER_HOST="127.0.0.1"
VITE_PUSHER_PORT=80
VITE_PUSHER_SCHEME="http"
VITE_PUSHER_APP_CLUSTER="mt1"
```

### Step 2: Run Database Migrations & Seeders
```powershell
php artisan migrate:fresh --seed
```

---

## 5. Build & Execution Commands

### Compile Frontend Assets (Production)
```powershell
npm run build
```

### Option A: Run All Services Concurrently (Laravel + Vite + Queue)
```powershell
composer run dev
```

### Option B: Run Backend Server Only
```powershell
php artisan serve --port=8000
```

### Option C: Run Frontend Hot-Reloading Only
```powershell
npm run dev
```

---

## 6. Access & Admin Credentials

* **Web Application URL**: [http://127.0.0.1:8000](http://127.0.0.1:8000)
* **Account setup**: On a fresh local development database, use the configured demo bootstrap account only if that environment was explicitly seeded. For a new ISP workspace, use `/onboarding/register`. Do not rely on a shared default password; set or reset credentials through the normal account flow.

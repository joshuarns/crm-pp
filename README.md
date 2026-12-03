# Gestor de Proyectos

Gestión de proyectos de la agencia: empresas (clientes) → proyectos → tareas, con tablero Kanban, lista de pendientes, comentarios e historial por tarea.

Laravel 13 · Livewire 3 / Volt · Tailwind CSS · SQLite (local).

## Instalación local

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install && npm run build
php artisan serve --port=8001
```

## Accesos demo (solo local)

| Perfil | Correo | Contraseña |
|---|---|---|
| Administrador | admin@demo.test | password |

En producción no se corre el seeder demo; los roles y el primer administrador se crean con:

```bash
php artisan db:seed --class=RolePermissionSeeder --force
php artisan app:create-admin "Nombre" correo@dominio.com   # pide la contraseña de forma oculta
```

## Pruebas

```bash
php artisan test
```

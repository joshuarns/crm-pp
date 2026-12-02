# Gestor de Proyectos

Gestión de proyectos multi-empresa: clientes → proyectos → tareas, con tablero Kanban, lista de pendientes, comentarios e historial por tarea.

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
| Super-admin | super@demo.test | password |

En producción no se corre el seeder demo; el super-admin se crea con:

```bash
php artisan app:create-super-admin "Nombre" correo@dominio.com "contraseña"
```

## Pruebas

```bash
php artisan test
```

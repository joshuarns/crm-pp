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
| Colaborador | colaborador@demo.test | password |

En producción no se corre el seeder demo; los roles y el primer administrador se crean con:

```bash
php artisan db:seed --class=RolePermissionSeeder --force
php artisan app:create-admin "Nombre" correo@dominio.com   # pide la contraseña de forma oculta
```

## Avisos de vencimiento (cron)

El comando `tasks:notify-due` avisa (campana) de tareas que vencen mañana o que vencieron ayer. Programarlo una vez al día; en cPanel → Cron Jobs:

```
0 8 * * * cd ~/proyectos.proyectopublicitario.com && /opt/cpanel/ea-php83/root/usr/bin/php artisan tasks:notify-due > /dev/null 2>&1
```

## Pruebas

```bash
php artisan test
```

# Sistema de Stock de Medicamentos (PHP)

Aplicacion web en `HTML + CSS + PHP + MySQL` con:

- Manejo de stock de medicamentos.
- Roles de usuarios (`admin`, `farmaceutico`, `consulta`).
- Ficha kardex con historial de movimientos.
- Modulo de hospitales/centros.
- Modulo de pedidos de medicamentos a hospitales/centros.
- Reportes e informes con filtros por fechas.

## Requisitos

- PHP 8+
- MySQL / MariaDB
- Servidor web (Apache recomendado, XAMPP o similar)

## Instalacion

1. Crea la base de datos ejecutando el archivo `schema.sql`.
2. Ajusta credenciales en `config/database.php` (`host`, `database`, `username`, `password`).
3. Coloca el proyecto en tu servidor local (por ejemplo `htdocs` en XAMPP).
4. Abre `setup.php` para crear el primer usuario administrador.
5. Ingresa desde `index.php`.

## Modulos incluidos

- `index.php`: login.
- `dashboard.php`: resumen de indicadores de stock.
- `medicamentos.php`: CRUD de medicamentos y movimientos de entrada/salida.
- `hospitales.php`: registro y edicion de hospitales/centros.
- `pedidos.php`: pedidos a hospitales/centros con multiples medicamentos, descuento automatico de stock y anulacion con reversa.
- `kardex.php`: historial completo o filtrado por medicamento.
- `reportes.php`: reportes de stock, pedidos y kardex con filtros.
- `usuarios.php`: gestion de usuarios (solo `admin`).

## Nota

Los movimientos de stock y los pedidos se registran automaticamente en `kardex` y recalculan existencias del medicamento.
Al anular pedidos, el sistema repone stock y registra la reversa en kardex.

## Mejoras incluidas

- Busqueda por nombre en `medicamentos`.
- Busqueda por nombre/usuario en `usuarios`.
- Indicadores adicionales en dashboard (hospitales activos y pedidos registrados).

## Nota de actualizacion de BD

Si ya tenias la version anterior, aplica de nuevo `schema.sql` o crea las nuevas tablas:

- `medicine_order_items`
- nuevas columnas `total_items` y `total_quantity` en `medicine_orders`

La version actual maneja pedidos con multiples lineas de medicamentos.

Ejemplo rapido de migracion en una BD existente:

```sql
ALTER TABLE medicine_orders
    ADD COLUMN total_items INT NOT NULL DEFAULT 0,
    ADD COLUMN total_quantity INT NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS medicine_order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    medicine_id INT NOT NULL,
    quantity INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES medicine_orders(id),
    FOREIGN KEY (medicine_id) REFERENCES medicines(id)
);
```

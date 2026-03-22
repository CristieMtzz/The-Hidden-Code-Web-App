# Flujo de Suscripción y Pagos con Stripe

Este documento detalla el flujo de vida de una suscripción, desde la creación hasta la cancelación, y cómo el sistema maneja los eventos de Stripe mediante Webhooks.

## 1. Configuración Inicial

Para que el sistema funcione correctamente en producción, se deben realizar las siguientes acciones:

1.  **Actualizar Base de Datos**: Ejecutar el script `migration_update_enum.php` (o correr el SQL manualmente) para agregar el estado `past_due` a la tabla `suscripciones`.
2.  **Variables de Entorno**: Configurar `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` y `APP_ENV=production`.

## 2. Creación de Suscripción (Frontend -> Backend)

1.  **Frontend (`pago.html`)**:
    *   El usuario introduce sus datos de tarjeta en un elemento seguro de Stripe (Stripe Elements).
    *   Stripe devuelve un `payment_method_id`.
    *   El frontend envía este ID junto con el `plan_id` al backend (`public/payment.php`).

2.  **Backend (`PaymentController.php`)**:
    *   Verifica si el usuario ya tiene un `stripe_customer_id`. Si no, lo crea en Stripe.
    *   Asocia el método de pago al cliente.
    *   Crea la suscripción en Stripe (`\Stripe\Subscription::create`).
    *   Si el pago inicial es exitoso:
        *   Guarda la suscripción en la base de datos local (`suscripciones`) con estado `activa`.
        *   Guarda el registro del pago inicial en `pagos`.

## 3. Renovaciones Automáticas (Webhooks)

El sistema escucha eventos de Stripe en `public/webhook_stripe.php` para mantener la base de datos sincronizada.

### Evento: `invoice.payment_succeeded`
Este evento ocurre cada mes (o periodo) cuando se cobra la renovación.

1.  **Deduplicación**: El sistema verifica si el `payment_intent` ya existe en la tabla `pagos` para evitar registros dobles.
2.  **Actualización**:
    *   Busca la suscripción por `stripe_subscription_id`.
    *   Extiende la `fecha_fin` según el nuevo periodo reportado por Stripe.
    *   Asegura que el estado sea `activa` (útil si estaba en `past_due`).
3.  **Registro**: Crea un nuevo registro en la tabla `pagos`.

## 4. Manejo de Fallos (`past_due`)

### Evento: `invoice.payment_failed`
Ocurre si la tarjeta es rechazada durante la renovación.

1.  **Acción**: El sistema cambia el estado de la suscripción local a `past_due` (vencida/pendiente).
2.  **Consecuencia**: El usuario puede perder acceso a ciertas características, pero la suscripción **no se cancela** inmediatamente. Stripe reintentará el cobro según su configuración (Smart Retries).

## 5. Cancelación

### Cancelación Programada (`cancel_at_period_end`)
Si el usuario cancela su suscripción (desde Stripe Portal o nuestra UI futura):
*   Stripe envía `customer.subscription.updated`.
*   El sistema detecta `cancel_at_period_end: true`.
*   **No cancela inmediatamente**: Mantiene el estado `activa` (o similar) y actualiza `fecha_fin` para coincidir con el final del periodo pagado. El usuario mantiene acceso hasta esa fecha.

### Cancelación Definitiva (`customer.subscription.deleted`)
Ocurre cuando:
*   Se cumple la fecha de fin de una cancelación programada.
*   Stripe se rinde tras múltiples intentos fallidos de cobro.
*   Cancelación manual inmediata.

**Acción**: El sistema cambia el estado local a `cancelada` y el usuario pierde acceso.

---

## Resumen de Estados

| Estado Stripe | Estado Local | Significado | Acceso |
| :--- | :--- | :--- | :--- |
| `active` | `activa` | Todo correcto | ✅ Sí |
| `past_due` | `past_due` | Último pago falló, reintentando | ⚠️ Depende de lógica de negocio (Generalmente Sí con aviso) |
| `canceled` | `cancelada` | Suscripción terminada | ❌ No |
| `incomplete` | `activa` (temp) | Primer pago fallido/pendiente | ❌ No (hasta pago exitoso) |

# Tasks — Índice y línea de tiempo

Las tareas detalladas están separadas por capa:

- **Backend:** [`tasks-backend.md`](./tasks-backend.md) (B0–B9)
- **Frontend:** [`tasks-frontend.md`](./tasks-frontend.md) (F0–F8)

## Línea de tiempo combinada

El frontend de cada módulo arranca cuando su endpoint backend está listo (o con mocks MSW
a partir del contrato de B0.4).

| Orden | Backend | Frontend | Entregable |
|------|---------|----------|------------|
| 1 | B0 Análisis y diseño | — | Requisitos, ER y contrato de API |
| 2 | B1 Entorno | F0 Entorno | Ambos proyectos corriendo |
| 3 | B2 Persistencia · B3 Seeders | F1 Base de la app | BD sembrada · shell de la SPA |
| 4 | B4 Auth | F2 Auth | Login/registro funcionando por rol |
| 5 | B5 Especialidades y médicos | F3 Catálogo | Catálogo navegable |
| 6 | B6 Agendas | F6.3–F6.4 Agenda del médico | Médico configura disponibilidad |
| 7 | B7 Citas | F4 Reserva · F5 Mis citas · F6.1–F6.2 | Flujo principal de reserva completo |
| 8 | B8 Admin y notificaciones | F7 Panel admin · F8.1 Notificaciones | Paneles por rol completos |
| 9 | B9 Suite PHPUnit y cierre | F8.2–F8.5 Integración y cierre | Cobertura PHPUnit, integración y documentación |

```mermaid
flowchart LR
    B0 --> B1 --> B2 --> B3 --> B4 --> B5 --> B6 --> B7 --> B8 --> B9
    B1 --> F0 --> F1
    B4 --> F2
    F1 --> F2 --> F3
    B5 --> F3 --> F4
    B6 --> F6
    B7 --> F4 --> F5
    B7 --> F6
    B8 --> F7
    F5 --> F8
    F6 --> F8
    F7 --> F8
    B9 --> F8
```

## Definition of Done (global)

- [ ] Todos los escenarios de `specs/*/spec.md` cubiertos por tests automatizados (prioridad PHPUnit en backend)
- [ ] `php artisan test`, `./vendor/bin/pint --test` y `npm run test` en verde
- [ ] Integridad ante reservas duplicadas, transacciones y cero N+1 verificados con PHPUnit sobre PostgreSQL
- [ ] READMEs de backend y frontend actualizados

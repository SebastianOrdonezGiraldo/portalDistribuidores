# StockAlerts

Aviso único al distribuidor cuando vuelve un producto agotado, por correo o WhatsApp.

1. `StockAlertController` guarda el aviso (`stock_alerts`, uno abierto por usuario e ítem).
2. `stock-alerts:dispatch` corre cada 2 minutos: busca ítems con al menos 1 unidad
   disponible, marca el aviso y encola un job por canal.
3. `SendStockAlertJob` envía. Si el ítem se agotó otra vez antes de avisar, el aviso se reabre.

WhatsApp sale del número del asesor del cliente (`commercial_advisors.whatsapp_phone_number_id`)
con la plantilla `WHATSAPP_BACK_IN_STOCK_TEMPLATE`, que debe existir en la cuenta de cada asesor.
Solo se ofrece con `WHATSAPP_ENABLED=true`, token y asesor configurado. Fuera de producción solo
se envía a `WHATSAPP_ALLOWED_RECIPIENTS`.

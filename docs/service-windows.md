# Two service windows

Import `database/service-windows.sql` in phpMyAdmin for an existing installation. It adds Window 2 and the call event column if needed, preserving existing tickets and counter states. New installations use `database/schema.sql`.

Select Window 1 or Window 2 in the admin dashboard. Selection is remembered in this browser. Either signed-in operator can choose a window; selection is not an exclusive staff reservation. Availability indicates whether a customer is being served.

- Both windows take the oldest waiting ticket from one shared queue. Queue changes use the same Counter 1 row lock, so simultaneous calls cannot take the same ticket.
- Call Next completes the selected window's prior customer and calls the next waiting customer. If nobody is waiting, the current service remains unchanged.
- Recall increments only the selected window's call event. Complete Service finishes only that window's service and clears its current ticket.
- Pause/resume is under Queue settings and affects shared ticket intake. Waiting customers can still be served while intake is paused.
- Today's completed services, average wait before service, and queue length use actual records across both windows. Dates follow the database server timezone.

The ESP32 state endpoint defaults to Window 1 for compatibility. A second device can request `api/api.php?action=get_device_state&counter_id=2`. Events are tracked per window. Existing firmware must request the corresponding window before a second physical display/buzzer can announce its calls.

The public display also lists each window's current ticket.

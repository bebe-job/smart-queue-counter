# Service windows

Import `database/service-windows.sql` in phpMyAdmin for an existing installation. It adds Window 2 and the call event column if needed, preserving existing tickets and counter states. New installations use `database/schema.sql`.

The queue is shared and has no office-specific assignment. Start with Window 1 and Window 2, then use **+ Add Window** beside Service Window Status to create Window 3, Window 4, and so on. Each new window is saved in the existing `counter_status` table and immediately selected. No additional database migration is required for adding windows.

Select any saved window in the admin dashboard. Selection is remembered in this browser. Other dashboards and the public display pick up new windows on their next refresh. Either signed-in operator can choose a window; selection is not an exclusive staff reservation. Availability indicates whether a customer is being served.

- All windows take the oldest waiting ticket from one shared queue. Queue changes and window creation use the same Counter 1 row lock, so simultaneous calls cannot take the same ticket and simultaneous window additions get distinct numbers.
- Call Next completes the selected window's prior customer and calls the next waiting customer. If nobody is waiting, the current service remains unchanged.
- Recall increments only the selected window's call event. Complete Service finishes only that window's service and clears its current ticket.
- The admin dashboard shows service controls and window status; IR sensor status and ticket pause/resume controls are not displayed.
- Today's completed services, average wait before service, and queue length use actual records across all windows. Dates follow the database server timezone.

The single-window ESP32 state endpoint defaults to Window 1 for compatibility. A device can request a particular window with `api/api.php?action=get_device_state&counter_id=3`. The current `smartqueue/smartqueue.ino` firmware instead polls `api/api.php?action=get_device_states`, which returns all windows with their current ticket and individual call event sequence. One shared buzzer therefore announces Call Next and Recall at any window, including newly added windows, without changing firmware configuration. Selecting a different window or completing service does not produce a call event. Re-upload the firmware after updating the website to enable this behavior on a board running the older sketch.

The public display shows each saved window as a card with its current ticket and Serving or Available status, beside a Next in Line panel. Cards switch to Unavailable when the connection fails. It uses the same 1280px maximum width and viewport height as the admin dashboard, with scrolling inside the window and waiting lists. This display has no IR sensor panel or ticket-request button; ticket creation remains available through the existing API and hardware button.

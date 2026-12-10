# VikBooking Invoice Salutation

This WordPress plugin replaces `{anrede}` in VikBooking invoice emails with the
value of VikBooking custom field ID 15.

The replacement runs through VikBooking's `before_send_mail` hook and only
changes a message when it contains `{anrede}` and has a generated invoice PDF
attached. The field value is read from the booking linked to that invoice.

## Use

1. Activate **VikBooking Invoice Salutation** in WordPress under **Plugins**.
2. In the VikBooking invoice-generation cron job's HTML email template, use
   `{anrede}` where the salutation should appear.
3. Keep the custom field's label as **Anrede** (or ensure the stored booking
   data uses the field label configured for custom field ID 15).

No VikBooking plugin files need to be edited.

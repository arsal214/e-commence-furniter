<!doctype html>
<html>
<body style="margin:0;background:#F3F4F6;font-family:Arial,sans-serif;color:#111827">
  <div style="max-width:480px;margin:0 auto;padding:24px 16px">
    <div style="background:#fff;border-radius:16px;padding:28px">
      <b style="font-size:18px">Peyton Ghalib</b>
      <p style="font-size:15px;line-height:1.5">Hi {{ $user->name }}, the email on your account was just changed to <b>{{ $user->email }}</b>. We will no longer send account emails to this address.</p>
      <table style="font-size:14px;line-height:1.7;border-collapse:collapse">
        <tr><td style="color:#6B7280;padding-right:16px">Device</td><td><b>{{ $device }}</b></td></tr>
        <tr><td style="color:#6B7280;padding-right:16px">Location</td><td><b>{{ $where }}</b></td></tr>
        <tr><td style="color:#6B7280;padding-right:16px">Time</td><td><b>{{ $when }}</b></td></tr>
      </table>
      <p style="font-size:14px;line-height:1.5">If this was you, you don't need to do anything.</p>
      <p style="font-size:14px;line-height:1.5"><b>If this wasn't you</b>, someone may have taken over your account. Contact us at info@peytonghalib.com right away so we can lock it.</p>
      <p style="font-size:12px;color:#6B7280">Location is estimated from the internet address and may be approximate.</p>
    </div>
    <p style="font-size:12px;color:#6B7280;text-align:center">Peyton Ghalib LLC · 200 Orient Ave STE 2B, Jersey City, NJ 07305 · info@peytonghalib.com</p>
  </div>
</body>
</html>

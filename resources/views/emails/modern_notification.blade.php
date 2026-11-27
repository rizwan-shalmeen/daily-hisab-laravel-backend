<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ $subject ?? 'Daily Hisab Notification' }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #F8FAFC; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1E293B;">
  <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #F8FAFC; padding: 30px 10px;">
    <tr>
      <td align="center">
        <!-- Main Card Container -->
        <table width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width: 600px; background-color: #FFFFFF; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.06); border: 1px solid #E2E8F0;">
          
          <!-- Modern Brand Header -->
          <tr>
            <td style="background: linear-gradient(135deg, #059669 0%, #10B981 100%); background-color: #059669; padding: 28px 32px; text-align: left;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0">
                <tr>
                  <td>
                    <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #FFFFFF; letter-spacing: -0.5px;">
                      Daily Hisab <span style="font-size: 14px; font-weight: 500; opacity: 0.9; margin-left: 6px;">روزانہ حساب</span>
                    </h1>
                    <p style="margin: 4px 0 0 0; font-size: 13px; color: #D1FAE5; font-weight: 500;">
                      Automated Financial & Committee Alerts
                    </p>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Notification Hero Banner -->
          <tr>
            <td style="padding: 32px 32px 20px 32px; text-align: left;">
              <h2 style="margin: 0 0 12px 0; font-size: 20px; font-weight: 700; color: #0F172A;">
                {{ $title }}
              </h2>
              <p style="margin: 0; font-size: 15px; line-height: 24px; color: #475569;">
                {{ $bodyText }}
              </p>
            </td>
          </tr>

          <!-- Data / Metadata Table (if items provided) -->
          @if(!empty($details) && count($details) > 0)
          <tr>
            <td style="padding: 10px 32px 24px 32px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px; overflow: hidden;">
                @foreach($details as $key => $val)
                <tr style="border-bottom: 1px solid #E2E8F0;">
                  <td style="padding: 12px 16px; font-size: 13px; font-weight: 600; color: #64748B; width: 40%; text-transform: uppercase; letter-spacing: 0.5px;">
                    {{ $key }}
                  </td>
                  <td style="padding: 12px 16px; font-size: 14px; font-weight: 700; color: #0F172A; text-align: right;">
                    {{ $val }}
                  </td>
                </tr>
                @endforeach
              </table>
            </td>
          </tr>
          @endif

          <!-- Call to Action / Info Box -->
          @if(!empty($actionUrl))
          <tr>
            <td style="padding: 0 32px 28px 32px; text-align: center;">
              <a href="{{ $actionUrl }}" style="display: inline-block; background-color: #059669; color: #FFFFFF; font-size: 14px; font-weight: 700; text-decoration: none; padding: 14px 28px; border-radius: 8px; box-shadow: 0 2px 6px rgba(5,150,105,0.3);">
                {{ $actionText ?? 'View in Daily Hisab' }}
              </a>
            </td>
          </tr>
          @endif

          <!-- Security & Help Note -->
          <tr>
            <td style="padding: 0 32px 28px 32px;">
              <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #ECFDF5; border-radius: 8px; border: 1px solid #A7F3D0; padding: 12px 16px;">
                <tr>
                  <td style="font-size: 13px; color: #065F46; line-height: 18px;">
                    💡 <strong>Tip:</strong> You received this email because you are a registered member or contact on <strong>Daily Hisab</strong>. Download our Android app to manage your Bachat Committees and Udhaar registers in real-time.
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Modern Footer -->
          <tr>
            <td style="background-color: #0F172A; padding: 24px 32px; text-align: center;">
              <p style="margin: 0 0 6px 0; font-size: 12px; color: #94A3B8; font-weight: 500;">
                Daily Hisab - Safe & Transparent Ledger for Pakistan
              </p>
              <p style="margin: 0; font-size: 11px; color: #64748B;">
                &copy; {{ date('Y') }} Daily Hisab. All rights reserved. Automatically generated notification.
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>

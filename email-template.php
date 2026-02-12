<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Verification Code</title>
</head>
<body style="margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; background-color: #f5f5f5;">
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f5f5f5; padding: 40px 20px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" border="0" style="background-color: #ffffff; border-radius: 20px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.1);">
                    <!-- Header -->
                    <tr>
                        <td align="center" style="padding: 30px 40px 20px 40px;">
                            <div style="font-size: 18px; font-weight: 600; color: #333333; line-height: 1.3;">
                                Barangay Capri Authentication
                            </div>
                            <div style="font-size: 12px; color: #888888; margin-top: 5px;">
                                lgu1.infrastructureutilities@gmail.com
                            </div>
                        </td>
                    </tr>

                    <!-- Content Area with Green Border -->
                    <tr>
                        <td style="padding: 0 40px 40px 40px;">
                            <table width="100%" cellpadding="0" cellspacing="0" border="0" style="border: 3px solid #4CAF50; border-radius: 16px; overflow: hidden;">
                                <tr>
                                    <td style="padding: 30px;">
                                        <!-- Verification Code Title -->
                                        <h1 style="margin: 0 0 20px 0; font-size: 28px; font-weight: 700; color: #4CAF50; text-align: left;">
                                            Verification Code
                                        </h1>

                                        <!-- Message -->
                                        <p style="margin: 0 0 25px 0; font-size: 15px; color: #555555; line-height: 1.6;">
                                            Hello, your One-Time Password (OTP) for login is:
                                        </p>

                                        <!-- OTP Code Box -->
                                        <div style="background-color: #f5f5f5; border-radius: 12px; padding: 25px; text-align: center; margin: 0 0 25px 0;">
                                            <div style="font-size: 42px; font-weight: 700; letter-spacing: 8px; color: #333333; font-family: 'Courier New', monospace;">
                                                <?php echo $otp; ?>
                                            </div>
                                        </div>

                                        <!-- Expiry Notice -->
                                        <p style="margin: 0; font-size: 14px; color: #888888; text-align: left;">
                                            This code will expire in <strong style="color: #f44336;">2 minutes</strong>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Security Notice -->
                    <tr>
                        <td style="padding: 0 40px 30px 40px;">
                            <div style="background-color: #fff3e0; border-left: 4px solid #ff9800; border-radius: 8px; padding: 15px;">
                                <p style="margin: 0; font-size: 13px; color: #e65100; line-height: 1.5;">
                                    <strong>🔒 Security Notice:</strong> Never share this code with anyone. Our team will never ask for your OTP.
                                </p>
                            </div>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 0 40px 30px 40px; text-align: center;">
                            <div style="border-top: 1px solid #e0e0e0; padding-top: 20px;">
                                <p style="margin: 0 0 8px 0; font-size: 12px; color: #888888;">
                                    This is an automated message from Barangay Capri LGU Portal
                                </p>
                                <p style="margin: 0; font-size: 11px; color: #aaaaaa;">
                                    If you didn't request this code, please ignore this email or contact support.
                                </p>
                            </div>
                        </td>
                    </tr>
                </table>

                <!-- Email Footer Text -->
                <table width="600" cellpadding="0" cellspacing="0" border="0" style="margin-top: 20px;">
                    <tr>
                        <td align="center" style="padding: 0 20px;">
                            <p style="margin: 0; font-size: 11px; color: #999999; line-height: 1.5;">
                                © <?php echo date('Y'); ?> Barangay Capri. All rights reserved.<br>
                                This email was sent to you as part of our authentication process.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
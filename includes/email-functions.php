<?php
// Include PHPMailer classes
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

// Make sure PHPMailer files are included
require_once __DIR__ . '/../includes/Exception.php';
require_once __DIR__ . '/../includes/PHPMailer.php';
require_once __DIR__ . '/../includes/SMTP.php';

/**
 * Send an HTML email using PHPMailer
 *
 * @param string $to Recipient email address
 * @param string $subject Email subject
 * @param string $message HTML message content
 * @param string $from_name Sender name
 * @param string $from_email Sender email
 * @return bool Whether the email was sent successfully
 */
function sendHtmlEmail($to, $subject, $message, $from_name = 'CodeQuest', $from_email = 'ahadnawaz738@gmail.com')
{
    // Include PHPMailer classes if not already included
    if (!class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        require_once __DIR__ . '/../PHPMailer/Exception.php';
        require_once __DIR__ . '/../PHPMailer/PHPMailer.php';
        require_once __DIR__ . '/../PHPMailer/SMTP.php';
    }

    try {
        // Create a new PHPMailer instance
        $mail = new PHPMailer(true);

        // Server settings
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'ahadnawaz738@gmail.com';
        $mail->Password = 'YOUR_GMAIL_APP_PASSWORD';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = 465;

        // Recipients
        $mail->setFrom($from_email, $from_name);
        $mail->addAddress($to);
        $mail->addReplyTo($from_email, $from_name);

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $message;

        // Create plain text version
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $message));

        // Send the email
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Failed to send email to {$to} with subject: {$subject}. Error: {$mail->ErrorInfo}");
        return false;
    }
}

/**
 * Send verification email to newly registered user
 *
 * @param string $email User's email address
 * @param string $name User's name
 * @param string $token Verification token
 * @return bool Whether the email was sent successfully
 */
function sendVerificationEmail($email, $name, $token)
{
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $verification_link = $protocol . '://' . $host . '/CodeQuest/verify.php?token=' . urlencode($token);

    $subject = 'Verify Your CodeQuest Account';

    $message = getVerificationEmailTemplate($name, $verification_link);

    return sendHtmlEmail($email, $subject, $message);
}

/**
 * Send password reset email
 *
 * @param string $email User's email address
 * @param string $name User's name
 * @param string $reset_token Password reset token
 * @return bool Whether the email was sent successfully
 */
function sendPasswordResetEmail($email, $name, $reset_token)
{
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $reset_link = $protocol . '://' . $host . '/CodeQuest/reset-password.php?token=' . urlencode($reset_token);

    $subject = 'Password Reset Request - CodeQuest';

    $message = getPasswordResetEmailTemplate($name, $reset_link);

    return sendHtmlEmail($email, $subject, $message);
}

/**
 * Send article submission status notification
 *
 * @param array $submission Submission data (name, email, title)
 * @param string $status New status (approved or rejected)
 * @param string $notes Admin notes/feedback
 * @return bool Whether the email was sent successfully
 */
function sendSubmissionStatusEmail($submission, $status, $notes = '')
{
    $to = $submission['email'];
    $subject = 'Your Challenge/Tutorial Idea: ' . $submission['title'];

    $message = getSubmissionStatusEmailTemplate($submission, $status, $notes);

    return sendHtmlEmail($to, $subject, $message);
}

/**
 * Get verification email HTML template
 */
function getVerificationEmailTemplate($name, $verification_link)
{
    return "
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Verify Your CodeQuest Account</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
                background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
                margin: 0;
                padding: 40px 20px;
                color: #1f2937;
                line-height: 1.7;
                font-feature-settings: 'kern' 1, 'liga' 1;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
            }

            .email-wrapper {
                max-width: 680px;
                margin: 0 auto;
                background: transparent;
            }

            .container {
                background: linear-gradient(135deg, #ffffff 0%, #f9fafb 100%);
                border-radius: 24px;
                overflow: hidden;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25), 0 0 0 1px rgba(255, 255, 255, 0.05);
                position: relative;
            }

            .container::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #4facfe 100%);
                opacity: 0.02;
                z-index: 1;
            }

            .container > * {
                position: relative;
                z-index: 2;
            }

            .header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 50%, #4facfe 100%);
                color: white;
                padding: 60px 40px;
                text-align: center;
                position: relative;
                overflow: hidden;
            }

            .header::before {
                content: '';
                position: absolute;
                top: -50%;
                right: -50%;
                width: 100%;
                height: 100%;
                background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
                animation: float 8s ease-in-out infinite;
            }

            @keyframes float {
                0%, 100% { transform: translateY(0px) rotate(0deg); }
                50% { transform: translateY(-30px) rotate(180deg); }
            }

            .header-content {
                position: relative;
                z-index: 2;
            }

            .logo {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 12px;
                margin-bottom: 16px;
            }

            .logo-icon {
                font-size: 48px;
                filter: drop-shadow(0 4px 8px rgba(255, 255, 255, 0.3));
            }

            .header h1 {
                margin: 0;
                font-size: 36px;
                font-weight: 800;
                letter-spacing: -0.025em;
            }

            .header .subtitle {
                margin: 16px 0 0 0;
                opacity: 0.95;
                font-size: 18px;
                font-weight: 500;
                letter-spacing: 0.025em;
            }

            .content {
                background: linear-gradient(135deg, #ffffff 0%, #f9fafb 100%);
                padding: 60px 40px;
            }

            .content h2 {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin: 0 0 24px 0;
                font-size: 32px;
                font-weight: 800;
                letter-spacing: -0.025em;
            }

            .content p {
                margin-bottom: 20px;
                font-size: 17px;
                color: #4b5563;
                font-weight: 400;
            }

            .cta-section {
                text-align: center;
                margin: 40px 0;
                padding: 40px 0;
            }

            .verify-button {
                display: inline-block;
                padding: 20px 40px;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: rgb(255, 255, 255);
                text-decoration: none;
                font-weight: 700;
                font-size: 18px;
                border-radius: 16px;
                transition: all 300ms ease;
                box-shadow: 0 10px 15px -3px rgba(102, 126, 234, 0.4), 0 4px 6px -2px rgba(102, 126, 234, 0.05);
                position: relative;
                overflow: hidden;
            }

            .verify-button::before {
                content: '';
                position: absolute;
                top: 0;
                left: -100%;
                width: 100%;
                height: 100%;
                background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
                transition: all 300ms ease;
            }

            .verify-button:hover::before {
                left: 100%;
            }

            .verify-button:hover {
                transform: translateY(-3px);
                box-shadow: 0 20px 25px -5px rgba(102, 126, 234, 0.4), 0 10px 10px -5px rgba(102, 126, 234, 0.04);
            }

            .info-card {
                background: linear-gradient(135deg, #e0f7ff 0%, rgba(79, 172, 254, 0.1) 100%);
                border: 1px solid rgba(79, 172, 254, 0.2);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                position: relative;
                overflow: hidden;
            }

            .info-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #4facfe;
                opacity: 0.05;
                z-index: 1;
            }

            .info-card > * {
                position: relative;
                z-index: 2;
            }

            .info-card .icon {
                font-size: 24px;
                margin-right: 12px;
            }

            .info-card strong {
                color: #0369a1;
                font-weight: 700;
            }

            .info-card-content {
                color: #0c4a6e;
                font-size: 16px;
                line-height: 1.6;
            }

            .link-section {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                border: 2px solid #e2e8f0;
            }

            .link-section p {
                margin-bottom: 16px;
                font-size: 16px;
                color: #475569;
                font-weight: 500;
            }

            .link-text {
                word-wrap: break-word;
                word-break: break-all;
                background: #ffffff;
                padding: 20px;
                border-radius: 12px;
                border: 2px solid #667eea;
                font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
                font-size: 14px;
                color: #667eea;
                font-weight: 600;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            }

            .warning-card {
                background: linear-gradient(135deg, #fef3c7 0%, rgba(245, 158, 11, 0.1) 100%);
                border: 1px solid rgba(245, 158, 11, 0.2);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                position: relative;
                overflow: hidden;
            }

            .warning-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #f59e0b;
                opacity: 0.05;
                z-index: 1;
            }

            .warning-card > * {
                position: relative;
                z-index: 2;
            }

            .warning-card .icon {
                font-size: 24px;
                margin-right: 12px;
            }

            .warning-card strong {
                color: #92400e;
                font-weight: 700;
            }

            .warning-card-content {
                color: #78350f;
                font-size: 16px;
                line-height: 1.6;
            }

            .features-grid {
                display: table;
                width: 100%;
                margin: 40px 0;
            }

            .feature-item {
                display: table-row;
                margin-bottom: 16px;
            }

            .feature-icon {
                display: table-cell;
                width: 60px;
                vertical-align: top;
                padding-right: 16px;
                font-size: 24px;
            }

            .feature-content {
                display: table-cell;
                vertical-align: top;
            }

            .feature-title {
                font-weight: 700;
                color: #1f2937;
                font-size: 16px;
                margin-bottom: 4px;
            }

            .feature-description {
                color: #6b7280;
                font-size: 14px;
                line-height: 1.5;
            }

            .footer {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                text-align: center;
                padding: 40px;
                border-top: 1px solid #e5e7eb;
            }

            .footer-content {
                color: #6b7280;
                font-size: 14px;
                line-height: 1.6;
            }

            .footer-content p {
                margin-bottom: 8px;
            }

            .footer-content .copyright {
                font-weight: 600;
                color: #374151;
            }

            .social-links {
                margin: 24px 0 16px 0;
            }

            .social-links a {
                display: inline-block;
                margin: 0 8px;
                padding: 8px;
                background: #ffffff;
                border-radius: 8px;
                text-decoration: none;
                font-size: 18px;
                box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
                transition: all 300ms ease;
            }

            .social-links a:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            }

            /* Mobile Responsive */
            @media only screen and (max-width: 600px) {
                body {
                    padding: 20px 10px;
                }

                .header {
                    padding: 40px 20px;
                }

                .header h1 {
                    font-size: 28px;
                }

                .content {
                    padding: 40px 20px;
                }

                .content h2 {
                    font-size: 24px;
                }

                .verify-button {
                    padding: 16px 32px;
                    font-size: 16px;
                }

                .info-card,
                .warning-card,
                .link-section {
                    padding: 20px;
                }

                .footer {
                    padding: 30px 20px;
                }
            }
        </style>
    </head>
    <body>
        <div class='email-wrapper'>
            <div class='container'>
                <div class='header'>
                    <div class='header-content'>
                        <div class='logo'>
                            <span class='logo-icon'>💻</span>
                            <h1>CodeQuest</h1>
                        </div>
                        <p class='subtitle'>Welcome to Your Coding Journey</p>
                    </div>
                </div>

                <div class='content'>
                    <h2>Welcome " . htmlspecialchars($name) . "!</h2>
                    <p>Thank you for creating an account with CodeQuest. We're excited to have you join our community of aspiring developers and coding enthusiasts who are taking control of their learning journey.</p>

                    <p>To complete your registration and unlock all the powerful features CodeQuest has to offer, please verify your email address by clicking the button below:</p>

                    <div class='cta-section'>
                        <a href='" . htmlspecialchars($verification_link) . "' class='verify-button'>✨ Verify Email Address</a>
                    </div>

                    <div class='info-card'>
                        <div class='info-card-content'>
                            <span class='icon'>🚀</span>
                            <strong>What's Next?</strong><br>
                            Once verified, you'll have full access to our comprehensive coding platform including interactive code challenges, expert programming tutorials, project templates, and much more!
                        </div>
                    </div>

                    <div class='features-grid'>
                        <div class='feature-item'>
                            <div class='feature-icon'>💡</div>
                            <div class='feature-content'>
                                <div class='feature-title'>AI-Powered Code Assistant</div>
                                <div class='feature-description'>Get instant insights and solutions for your coding problems</div>
                            </div>
                        </div>
                        <div class='feature-item'>
                            <div class='feature-icon'>📚</div>
                            <div class='feature-content'>
                                <div class='feature-title'>Expert Coding Tutorials</div>
                                <div class='feature-description'>Access our library of in-depth programming guides and articles</div>
                            </div>
                        </div>
                        <div class='feature-item'>
                            <div class='feature-icon'>🏆</div>
                            <div class='feature-content'>
                                <div class='feature-title'>Interactive Coding Challenges</div>
                                <div class='feature-description'>Test your skills with daily quizzes and competitive challenges</div>
                            </div>
                        </div>
                        <div class='feature-item'>
                            <div class='feature-icon'>📈</div>
                            <div class='feature-content'>
                                <div class='feature-title'>Progress Tracking & Analytics</div>
                                <div class='feature-description'>Monitor your learning journey and track your coding achievements</div>
                            </div>
                        </div>
                    </div>

                    <div class='warning-card'>
                        <div class='warning-card-content'>
                            <span class='icon'>⏰</span>
                            <strong>Important:</strong> This verification link will expire in 24 hours for your security. Please verify your account as soon as possible to ensure uninterrupted access to all features.
                        </div>
                    </div>

                    <div class='link-section'>
                        <p><strong>Having trouble with the button?</strong> Copy and paste this link into your browser:</p>
                        <div class='link-text'>" . htmlspecialchars($verification_link) . "</div>
                    </div>

                    <p>If you didn't create this account, please ignore this email and the account will not be activated. Your security is our priority.</p>

                    <p style='margin-top: 40px;'>Best regards,<br><strong>The CodeQuest Team</strong></p>
                </div>

                <div class='footer'>
                    <div class='footer-content'>
                        <div class='social-links'>
                            <a href='#' style='color: #1da1f2;'>📘</a>
                            <a href='#' style='color: #1da1f2;'>🐦</a>
                            <a href='#' style='color: #0077b5;'>💼</a>
                            <a href='#' style='color: #e4405f;'>📷</a>
                        </div>
                        <p class='copyright'>&copy; " . date('Y') . " CodeQuest Coding Platform. All rights reserved.</p>
                        <p>This email was sent to you because you created an account with CodeQuest.</p>
                        <p>This is an automated message. Please do not reply to this email.</p>
                        <p style='margin-top: 16px; font-size: 12px; color: #9ca3af;'>
                            CodeQuest is dedicated to providing educational content and tools for programming.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>";
}

/**
 * Get password reset email HTML template
 */
function getPasswordResetEmailTemplate($name, $reset_link)
{
    return "
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Password Reset - CodeQuest</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
                background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
                margin: 0;
                padding: 40px 20px;
                color: #1f2937;
                line-height: 1.7;
                font-feature-settings: 'kern' 1, 'liga' 1;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
            }

            .email-wrapper {
                max-width: 680px;
                margin: 0 auto;
                background: transparent;
            }

            .container {
                background: linear-gradient(135deg, #ffffff 0%, #f9fafb 100%);
                border-radius: 24px;
                overflow: hidden;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25), 0 0 0 1px rgba(255, 255, 255, 0.05);
                position: relative;
            }

            .container::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: linear-gradient(135deg, #ef4444 0%, #dc2626 50%, #b91c1c 100%);
                opacity: 0.02;
                z-index: 1;
            }

            .container > * {
                position: relative;
                z-index: 2;
            }

            .header {
                background: linear-gradient(135deg, #ef4444 0%, #dc2626 50%, #b91c1c 100%);
                color: white;
                padding: 60px 40px;
                text-align: center;
                position: relative;
                overflow: hidden;
            }

            .header::before {
                content: '';
                position: absolute;
                top: -50%;
                right: -50%;
                width: 100%;
                height: 100%;
                background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
                animation: float 8s ease-in-out infinite;
            }

            @keyframes float {
                0%, 100% { transform: translateY(0px) rotate(0deg); }
                50% { transform: translateY(-30px) rotate(180deg); }
            }

            .header-content {
                position: relative;
                z-index: 2;
            }

            .logo {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 12px;
                margin-bottom: 16px;
            }

            .logo-icon {
                font-size: 48px;
                filter: drop-shadow(0 4px 8px rgba(255, 255, 255, 0.3));
            }

            .header h1 {
                margin: 0;
                font-size: 36px;
                font-weight: 800;
                letter-spacing: -0.025em;
            }

            .header .subtitle {
                margin: 16px 0 0 0;
                opacity: 0.95;
                font-size: 18px;
                font-weight: 500;
                letter-spacing: 0.025em;
            }

            .content {
                background: linear-gradient(135deg, #ffffff 0%, #f9fafb 100%);
                padding: 60px 40px;
            }

            .content h2 {
                background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin: 0 0 24px 0;
                font-size: 32px;
                font-weight: 800;
                letter-spacing: -0.025em;
            }

            .content p {
                margin-bottom: 20px;
                font-size: 17px;
                color: #4b5563;
                font-weight: 400;
            }

            .cta-section {
                text-align: center;
                margin: 40px 0;
                padding: 40px 0;
            }

            .reset-button {
                display: inline-block;
                padding: 20px 40px;
                background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
                color: white;
                text-decoration: none;
                font-weight: 700;
                font-size: 18px;
                border-radius: 16px;
                transition: all 300ms ease;
                box-shadow: 0 10px 15px -3px rgba(239, 68, 68, 0.4), 0 4px 6px -2px rgba(239, 68, 68, 0.05);
                position: relative;
                overflow: hidden;
            }

            .reset-button::before {
                content: '';
                position: absolute;
                top: 0;
                left: -100%;
                width: 100%;
                height: 100%;
                background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
                transition: all 300ms ease;
            }

            .reset-button:hover::before {
                left: 100%;
            }

            .reset-button:hover {
                transform: translateY(-3px);
                box-shadow: 0 20px 25px -5px rgba(239, 68, 68, 0.4), 0 10px 10px -5px rgba(239, 68, 68, 0.04);
            }

            .security-card {
                background: linear-gradient(135deg, #fee2e2 0%, rgba(239, 68, 68, 0.1) 100%);
                border: 1px solid rgba(239, 68, 68, 0.2);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                position: relative;
                overflow: hidden;
            }

            .security-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #ef4444;
                opacity: 0.05;
                z-index: 1;
            }

            .security-card > * {
                position: relative;
                z-index: 2;
            }

            .security-card .icon {
                font-size: 24px;
                margin-right: 12px;
            }

            .security-card strong {
                color: #dc2626;
                font-weight: 700;
            }

            .security-card-content {
                color: #b91c1c;
                font-size: 16px;
                line-height: 1.6;
            }

            .link-section {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                border: 2px solid #e2e8f0;
            }

            .link-section p {
                margin-bottom: 16px;
                font-size: 16px;
                color: #475569;
                font-weight: 500;
            }

            .link-text {
                word-wrap: break-word;
                word-break: break-all;
                background: #ffffff;
                padding: 20px;
                border-radius: 12px;
                border: 2px solid #ef4444;
                font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
                font-size: 14px;
                color: #ef4444;
                font-weight: 600;
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            }

            .security-tips {
                background: linear-gradient(135deg, #e0f7ff 0%, rgba(79, 172, 254, 0.1) 100%);
                border: 1px solid rgba(79, 172, 254, 0.2);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                position: relative;
                overflow: hidden;
            }

            .security-tips::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #4facfe;
                opacity: 0.05;
                z-index: 1;
            }

            .security-tips > * {
                position: relative;
                z-index: 2;
            }

            .security-tips h3 {
                color: #0369a1;
                font-size: 18px;
                font-weight: 700;
                margin-bottom: 16px;
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .security-tips ul {
                list-style: none;
                padding: 0;
                margin: 0;
            }

            .security-tips li {
                color: #0c4a6e;
                font-size: 15px;
                line-height: 1.6;
                margin-bottom: 8px;
                display: flex;
                align-items: flex-start;
                gap: 8px;
            }

            .security-tips li::before {
                content: '🔒';
                font-size: 14px;
                margin-top: 2px;
            }

            .footer {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                text-align: center;
                padding: 40px;
                border-top: 1px solid #e5e7eb;
            }

            .footer-content {
                color: #6b7280;
                font-size: 14px;
                line-height: 1.6;
            }

            .footer-content p {
                margin-bottom: 8px;
            }

            .footer-content .copyright {
                font-weight: 600;
                color: #374151;
            }

            /* Mobile Responsive */
            @media only screen and (max-width: 600px) {
                body {
                    padding: 20px 10px;
                }

                .header {
                    padding: 40px 20px;
                }

                .header h1 {
                    font-size: 28px;
                }

                .content {
                    padding: 40px 20px;
                }

                .content h2 {
                    font-size: 24px;
                }

                .reset-button {
                    padding: 16px 32px;
                    font-size: 16px;
                }

                .security-card,
                .security-tips,
                .link-section {
                    padding: 20px;
                }

                .footer {
                    padding: 30px 20px;
                }
            }
        </style>
    </head>
    <body>
        <div class='email-wrapper'>
            <div class='container'>
                <div class='header'>
                    <div class='header-content'>
                        <div class='logo'>
                            <span class='logo-icon'>💻</span>
                            <h1>CodeQuest</h1>
                        </div>
                        <p class='subtitle'>Password Reset Request</p>
                    </div>
                </div>

                <div class='content'>
                    <h2>Hello " . htmlspecialchars($name) . ",</h2>
                    <p>We received a request to reset your password for your CodeQuest account. If you made this request, you can reset your password by clicking the button below:</p>

                    <div class='cta-section'>
                        <a href='" . htmlspecialchars($reset_link) . "' class='reset-button'>🔐 Reset Password</a>
                    </div>

                    <div class='security-card'>
                        <div class='security-card-content'>
                            <span class='icon'>🔒</span>
                            <strong>Security Notice:</strong> This password reset link will expire in 1 hour for your security. If you didn't request this password reset, please ignore this email and your password will remain unchanged.
                        </div>
                    </div>

                    <div class='security-tips'>
                        <h3>🛡️ Password Security Tips</h3>
                        <ul>
                            <li>Use a strong, unique password that's at least 8 characters long</li>
                            <li>Include a mix of uppercase, lowercase, numbers, and special characters</li>
                            <li>Don't reuse passwords from other accounts</li>
                            <li>Consider using a password manager for better security</li>
                            <li>Enable two-factor authentication when available</li>
                        </ul>
                    </div>

                    <div class='link-section'>
                        <p><strong>Having trouble with the button?</strong> Copy and paste this link into your browser:</p>
                        <div class='link-text'>" . htmlspecialchars($reset_link) . "</div>
                    </div>

                    <p><strong>Important:</strong> For your security, this link can only be used once and will expire after 1 hour. If you need another reset link, please visit our password reset page again.</p>
                    <p>If you didn't request this password reset, someone may have entered your email address by mistake. You can safely ignore this email - your account remains secure.</p>

                    <p style='margin-top: 40px;'>Best regards,<br><strong>The CodeQuest Security Team</strong></p>
                </div>

                <div class='footer'>
                    <div class='footer-content'>
                        <p class='copyright'>&copy; " . date('Y') . " CodeQuest Coding Platform. All rights reserved.</p>
                        <p>This email was sent because a password reset was requested for your account.</p>
                        <p>This is an automated security message. Please do not reply to this email.</p>
                        <p style='margin-top: 16px; font-size: 12px; color: #9ca3af;'>
                            If you have security concerns, please contact our support team immediately.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>";
}

/**
 * Get submission status email HTML template
 */
function getSubmissionStatusEmailTemplate($submission, $status, $notes = '')
{
    $is_approved = ($status === 'approved');
    $status_color = $is_approved ? '#10b981' : '#6b7280';
    $status_bg_light = $is_approved ? '#d1fae5' : '#f3f4f6';
    $status_bg_gradient = $is_approved ? 'linear-gradient(135deg, #d1fae5 0%, rgba(16, 185, 129, 0.1) 100%)' : 'linear-gradient(135deg, #f3f4f6 0%, rgba(107, 114, 128, 0.1) 100%)';
    $status_border = $is_approved ? 'rgba(16, 185, 129, 0.2)' : 'rgba(107, 114, 128, 0.2)';
    $status_text = $is_approved ? 'Approved' : 'Under Review';
    $header_text = $is_approved ? 'Great News!' : 'Update on Your Submission';
    $header_gradient = $is_approved ? 'linear-gradient(135deg, #10b981 0%, #059669 50%, #047857 100%)' : 'linear-gradient(135deg, #6b7280 0%, #4b5563 50%, #374151 100%)';
    $content_gradient = $is_approved ? 'linear-gradient(135deg, #10b981 0%, #059669 100%)' : 'linear-gradient(135deg, #6b7280 0%, #4b5563 100%)';

    $message = "
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Challenge/Tutorial Submission Update - CodeQuest</title>
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }

            body {
                font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
                background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
                margin: 0;
                padding: 40px 20px;
                color: #1f2937;
                line-height: 1.7;
                font-feature-settings: 'kern' 1, 'liga' 1;
                -webkit-font-smoothing: antialiased;
                -moz-osx-font-smoothing: grayscale;
            }

            .email-wrapper {
                max-width: 680px;
                margin: 0 auto;
                background: transparent;
            }

            .container {
                background: linear-gradient(135deg, #ffffff 0%, #f9fafb 100%);
                border-radius: 24px;
                overflow: hidden;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25), 0 0 0 1px rgba(255, 255, 255, 0.05);
                position: relative;
            }

            .container::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: " . ($is_approved ? 'linear-gradient(135deg, #10b981 0%, #059669 50%, #047857 100%)' : 'linear-gradient(135deg, #6b7280 0%, #4b5563 50%, #374151 100%)') . ';
                opacity: 0.02;
                z-index: 1;
            }

            .container > * {
                position: relative;
                z-index: 2;
            }

            .header {
                background: ' . $header_gradient . ";
                color: white;
                padding: 60px 40px;
                text-align: center;
                position: relative;
                overflow: hidden;
            }

            .header::before {
                content: '';
                position: absolute;
                top: -50%;
                right: -50%;
                width: 100%;
                height: 100%;
                background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
                animation: float 8s ease-in-out infinite;
            }

            @keyframes float {
                0%, 100% { transform: translateY(0px) rotate(0deg); }
                50% { transform: translateY(-30px) rotate(180deg); }
            }

            .header-content {
                position: relative;
                z-index: 2;
            }

            .logo {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 12px;
                margin-bottom: 16px;
            }

            .logo-icon {
                font-size: 48px;
                filter: drop-shadow(0 4px 8px rgba(255, 255, 255, 0.3));
            }

            .header h1 {
                margin: 0;
                font-size: 36px;
                font-weight: 800;
                letter-spacing: -0.025em;
            }

            .header .subtitle {
                margin: 16px 0 0 0;
                opacity: 0.95;
                font-size: 18px;
                font-weight: 500;
                letter-spacing: 0.025em;
            }

            .content {
                background: linear-gradient(135deg, #ffffff 0%, #f9fafb 100%);
                padding: 60px 40px;
            }

            .content h2 {
                background: " . $content_gradient . ";
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin: 0 0 24px 0;
                font-size: 32px;
                font-weight: 800;
                letter-spacing: -0.025em;
            }

            .content p {
                margin-bottom: 20px;
                font-size: 17px;
                color: #4b5563;
                font-weight: 400;
            }

            .article-card {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                border-radius: 20px;
                padding: 32px;
                margin: 32px 0;
                border: 2px solid #e2e8f0;
                position: relative;
                overflow: hidden;
            }

            .article-card::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                width: 6px;
                height: 100%;
                background: " . $content_gradient . ';
                z-index: 1;
            }

            .article-card-content {
                position: relative;
                z-index: 2;
            }

            .article-title {
                font-size: 20px;
                font-weight: 700;
                color: #1f2937;
                margin-bottom: 16px;
                line-height: 1.4;
            }

            .status-badge {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                padding: 12px 20px;
                background: ' . $status_bg_gradient . ';
                color: ' . $status_color . ';
                border: 1px solid ' . $status_border . ";
                border-radius: 12px;
                font-weight: 700;
                font-size: 16px;
                position: relative;
                overflow: hidden;
            }

            .status-badge::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: " . $status_color . ';
                opacity: 0.05;
                z-index: 1;
            }

            .status-badge > * {
                position: relative;
                z-index: 2;
            }

            .status-icon {
                font-size: 18px;
            }';
    if ($is_approved) {
        $message .= "
            .celebration-section {
                text-align: center;
                margin: 40px 0;
                padding: 40px;
                background: linear-gradient(135deg, #d1fae5 0%, rgba(16, 185, 129, 0.1) 100%);
                border: 1px solid rgba(16, 185, 129, 0.2);
                border-radius: 20px;
                position: relative;
                overflow: hidden;
            }

            .celebration-section::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #10b981;
                opacity: 0.05;
                z-index: 1;
            }

            .celebration-section > * {
                position: relative;
                z-index: 2;
            }

            .celebration-icon {
                font-size: 64px;
                margin-bottom: 16px;
                display: block;
            }

            .celebration-text {
                font-size: 24px;
                font-weight: 700;
                color: #047857;
                margin-bottom: 12px;
            }

            .celebration-subtext {
                font-size: 16px;
                color: #065f46;
                line-height: 1.6;
            }";
    }
    $message .= "
            .notes-section {
                background: linear-gradient(135deg, #fef3c7 0%, rgba(245, 158, 11, 0.1) 100%);
                border: 1px solid rgba(245, 158, 11, 0.2);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                position: relative;
                overflow: hidden;
            }

            .notes-section::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #f59e0b;
                opacity: 0.05;
                z-index: 1;
            }

            .notes-section > * {
                position: relative;
                z-index: 2;
            }

            .notes-header {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-bottom: 12px;
            }

            .notes-header strong {
                color: #92400e;
                font-weight: 700;
                font-size: 16px;
            }

            .notes-content {
                color: #78350f;
                font-size: 16px;
                line-height: 1.6;
                font-style: italic;
            }

            .next-steps {
                background: linear-gradient(135deg, #e0f7ff 0%, rgba(79, 172, 254, 0.1) 100%);
                border: 1px solid rgba(79, 172, 254, 0.2);
                border-radius: 16px;
                padding: 24px;
                margin: 32px 0;
                position: relative;
                overflow: hidden;
            }

            .next-steps::before {
                content: '';
                position: absolute;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: #4facfe;
                opacity: 0.05;
                z-index: 1;
            }

            .next-steps > * {
                position: relative;
                z-index: 2;
            }

            .next-steps h3 {
                color: #0369a1;
                font-size: 18px;
                font-weight: 700;
                margin-bottom: 16px;
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .next-steps ul {
                list-style: none;
                padding: 0;
                margin: 0;
            }

            .next-steps li {
                color: #0c4a6e;
                font-size: 15px;
                line-height: 1.6;
                margin-bottom: 8px;
                display: flex;
                align-items: flex-start;
                gap: 8px;
            }

            .next-steps li::before {
                content: '✨';
                font-size: 14px;
                margin-top: 2px;
            }

            .footer {
                background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
                text-align: center;
                padding: 40px;
                border-top: 1px solid #e5e7eb;
            }

            .footer-content {
                color: #6b7280;
                font-size: 14px;
                line-height: 1.6;
            }

            .footer-content p {
                margin-bottom: 8px;
            }

            .footer-content .copyright {
                font-weight: 600;
                color: #374151;
            }

            /* Mobile Responsive */
            @media only screen and (max-width: 600px) {
                body {
                    padding: 20px 10px;
                }

                .header {
                    padding: 40px 20px;
                }

                .header h1 {
                    font-size: 28px;
                }

                .content {
                    padding: 40px 20px;
                }

                .content h2 {
                    font-size: 24px;
                }

                .article-card,
                .notes-section,
                .next-steps {
                    padding: 20px;
                }

                .celebration-section {
                    padding: 30px 20px;
                }

                .celebration-icon {
                    font-size: 48px;
                }

                .celebration-text {
                    font-size: 20px;
                }

                .footer {
                    padding: 30px 20px;
                }
            }
        </style>
    </head>
    <body>
        <div class='email-wrapper'>
            <div class='container'>
                <div class='header'>
                    <div class='header-content'>
                        <div class='logo'>
                            <span class='logo-icon'>💻</span>
                            <h1>CodeQuest</h1>
                        </div>
                        <p class='subtitle'>" . $header_text . "</p>
                    </div>
                </div>

                <div class='content'>
                    <h2>Dear " . htmlspecialchars($submission['name']) . ",</h2>
                    <p>Thank you for your interest in contributing to CodeQuest's programming content library. We have an important update regarding your challenge or tutorial submission.</p>

                    <div class='article-card'>
                        <div class='article-card-content'>
                            <div class='article-title'>\"" . htmlspecialchars($submission['title']) . "\"</div>
                            <div class='status-badge'>
                                <span class='status-icon'>" . ($is_approved ? '✅' : '📋') . '</span>
                                <span>Status: ' . $status_text . '</span>
                            </div>
                        </div>
                    </div>';
    if ($is_approved) {
        $message .= "
                    <div class='celebration-section'>
                        <span class='celebration-icon'>🎉</span>
                        <div class='celebration-text'>Congratulations!</div>
                        <div class='celebration-subtext'>Your challenge/tutorial idea has been approved by our technical review team. We believe this content will provide valuable learning opportunities to our community.</div>
                    </div>

                    <p>Our content team will begin developing this challenge/tutorial, and you may be contacted if we need any additional information or insights from you during the creation process.</p>

                    <div class='next-steps'>
                        <h3>🚀 What Happens Next?</h3>
                        <ul>
                            <li>Our developers will create and test your challenge/tutorial</li>
                            <li>The content will be reviewed by our expert panel for accuracy and quality</li>
                            <li>You'll be credited as the idea contributor when published</li>
                            <li>We may reach out for additional insights or clarifications</li>
                            <li>You'll be notified when the challenge/tutorial goes live on our platform</li>
                        </ul>
                    </div>";
    } else {
        $message .= "
                    <p>After careful review by our technical team, we've decided not to proceed with this topic at this time. This decision doesn't reflect on the quality of your idea, but rather aligns with our current content strategy and development priorities.</p>

                    <p>We encourage you to submit other programming topics or challenges that you're passionate about in the future. Our content needs are constantly evolving, and we value community input.</p>

                    <div class='next-steps'>
                        <h3>💡 Future Opportunities</h3>
                        <ul>
                            <li>Consider submitting challenges in trending programming languages or frameworks</li>
                            <li>Focus on practical, real-world coding problems</li>
                            <li>Think about underserved programming topics in our library</li>
                            <li>Submit ideas that address common developer pain points</li>
                            <li>Keep an eye on our content submission guidelines</li>
                        </ul>
                    </div>";
    }
    if (!empty($notes)) {
        $message .= "
                    <div class='notes-section'>
                        <div class='notes-header'>
                            <span>📝</span>
                            <strong>" . ($is_approved ? "Editor's Note" : 'Editorial Feedback') . ":</strong>
                        </div>
                        <div class='notes-content'>\"" . htmlspecialchars($notes) . '"</div>
                    </div>';
    }
    $message .= "
                    <p>Thank you for your valuable contribution to improving programming education and awareness in our community. Your engagement helps us create better, more relevant content for everyone.</p>

                    <p style='margin-top: 40px;'>Best regards,<br><strong>The CodeQuest Content Team</strong></p>
                </div>

                <div class='footer'>
                    <div class='footer-content'>
                        <p class='copyright'>&copy; " . date('Y') . " CodeQuest Coding Platform. All rights reserved.</p>
                        <p>This email was sent regarding your challenge/tutorial submission to CodeQuest.</p>
                        <p>This is an automated message. Please do not reply to this email.</p>
                        <p style='margin-top: 16px; font-size: 12px; color: #9ca3af;'>
                            Continue contributing to programming education by submitting more challenge and tutorial ideas.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>";

    return $message;
}
?>

<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

requireRoles(['Admin', 'Factory Manager', 'Weighing Clerk']);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';



try {

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {
        throw new Exception("Invalid request data.");
    }

    $voucher_code = $data['voucher_code'] ?? '';
    $farmer_id    = (int)($data['farmer_id'] ?? 0);
    $net_weight   = $data['net_weight'] ?? '';
    $net_payout   = $data['net_payout'] ?? '';

    $database = new Database();
    $db = $database->getConnection();

    $stmt = $db->prepare("SELECT full_name FROM farmer WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $farmer_id]);

    $farmer = $stmt->fetch(PDO::FETCH_ASSOC);

    $farmer_name = $farmer['full_name'] ?? 'Farmer';

    // Test email
    $farmer_email = "shashini.umesha.test@gmail.com";

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = "smtp.gmail.com";
    $mail->SMTPAuth = true;
    $mail->Username = "umeshashashini168@gmail.com";
    $mail->Password = "zjuulfgwbcyfulwp";
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = 587;

    $mail->setFrom("your_factory_email@gmail.com", "Bio Tea ERP");
    $mail->addAddress($farmer_email, $farmer_name);

    $mail->isHTML(true);

    $mail->Subject = "Tea Leaf Collection Voucher - " . $voucher_code;

    $mail->Body = "
        <h2>Bio Tea ERP</h2>

        <p>Dear <b>{$farmer_name}</b>,</p>

        <p>Your voucher has been generated.</p>

        <table border='1' cellpadding='8' cellspacing='0'>
            <tr>
                <td><b>Voucher</b></td>
                <td>{$voucher_code}</td>
            </tr>

            <tr>
                <td><b>Net Weight</b></td>
                <td>{$net_weight}</td>
            </tr>

            <tr>
                <td><b>Net Payout</b></td>
                <td>{$net_payout}</td>
            </tr>
        </table>

        <br>

        Thank you.<br>
        Bio Tea Factory
    ";

    $mail->send();

    echo json_encode([
        "success" => true,
        "message" => "Email sent successfully."
    ]);

} catch (Throwable $e) {

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "line" => $e->getLine(),
        "file" => $e->getFile()
    ]);
}
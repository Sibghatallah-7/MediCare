<?php
declare(strict_types=1);

function report_settings(PDO $pdo): array
{
    $keys = ['pharmacy_name','pharmacy_address','pharmacy_phone','pharmacy_email','pharmacy_registration','pharmacy_logo','currency','tax_rate'];
    $placeholders = implode(',', array_fill(0,count($keys),'?'));
    $stmt = $pdo->prepare("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ($placeholders)");
    $stmt->execute($keys);
    $values = [];
    foreach ($stmt->fetchAll() as $row) {
        $values[$row['setting_key']] = $row['setting_value'];
    }
    $defaults = [
        'pharmacy_name'=>'MediCare','pharmacy_address'=>'Not Provided','pharmacy_phone'=>'Not Provided',
        'pharmacy_email'=>'Not Provided','pharmacy_registration'=>'Not Provided','pharmacy_logo'=>'','currency'=>'PKR','tax_rate'=>'0'
    ];
    return array_merge($defaults,$values);
}

function valid_report_date(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)) return false;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    return $d && $d->format('Y-m-d') === $value;
}

function report_reference(PDO $pdo,string $type): string
{
    $prefix = 'RPT-' . strtoupper(preg_replace('/[^a-z]+/i','',$type));
    do {
        $reference = $prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $check = $pdo->prepare('SELECT id FROM generated_reports WHERE report_reference=?');
        $check->execute([$reference]);
    } while ($check->fetch());
    return $reference;
}

function record_generated_report(PDO $pdo,string $reference,string $type,string $title,string $from,string $to,array $filters): void
{
    $stmt = $pdo->prepare('INSERT INTO generated_reports(report_reference,report_type,title,period_from,period_to,filters_json,generated_by) VALUES(?,?,?,?,?,?,?)');
    $stmt->execute([$reference,$type,$title,$from,$to,json_encode($filters,JSON_UNESCAPED_SLASHES),$_SESSION['user_id']??null]);
}

function report_date_time(?string $value=null): string
{
    return $value ? date('d M Y, h:i A',strtotime($value)) : date('d M Y, h:i A');
}

function report_value($value): string
{
    return e($value === null || trim((string)$value) === '' ? 'Not Provided' : $value);
}

<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../utils/response.php';
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed',405);
session_start();
$input = json_decode(file_get_contents('php://input'),true);
$id = (int)($input['id'] ?? 0);
[$token,$expires] = $_SESSION['simulation'][$id] ?? [null,0];
if (!$token || time()>$expires || !is_string($input['token'] ?? null) || !hash_equals($token,$input['token'])) {
    sendError('Simulation expired or already completed.',403);
}
$result = $input['result'] ?? '';
$wallet = $input['wallet'] ?? '';
if (!in_array($result,['Paid','Failed','Cancelled'],true) || !in_array($wallet,['GCash','Maya'],true)) {
    sendError('Select a demo wallet and outcome.');
}
$db = (new Database())->getConnection();
try {
    $db->beginTransaction();
    $query = $db->prepare("SELECT o.order_id FROM orders o JOIN payments p ON p.order_id=o.id
        WHERE o.id=? AND o.payment_method='simulator' AND o.payment_status='Pending'
        AND o.order_status='Pending' AND p.status='Pending' AND p.amount=o.total
        AND p.paymongo_link_id IS NULL AND p.paymongo_intent_id IS NULL FOR UPDATE");
    $query->execute([$id]);
    $ref = $query->fetchColumn();
    if (!$ref) {
        $db->rollBack();
        sendError('This order is no longer pending.',409);
    }
    $db->prepare('UPDATE payments SET status=?,metadata=? WHERE order_id=?')
        ->execute([$result,json_encode(['mode'=>'simulator','wallet'=>$wallet]),$id]);
    $db->prepare('UPDATE orders SET payment_status=?,order_status=? WHERE id=?')
        ->execute([$result,$result==='Paid'?'Approved':'Cancelled',$id]);
    $db->commit();
    unset($_SESSION['simulation'][$id]);
    sendResponse(true,'Simulation recorded',['order_id'=>$ref,'status'=>$result]);
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    sendError('Unable to record simulation.',500);
}

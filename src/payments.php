<?php
declare(strict_types=1);

const BALANCE_SERVICE_FILTER = "deleted_at IS NULL AND billable=1 AND status IN ('released','billed')";

function customer_balances(array $actor): array
{
    require_permission($actor,'finance.view');
    return transaction(function() use($actor) {
        $balances=[];
        foreach (companies($actor) as $company) {
            $balances[$company['id']]=$company+['service_cents'=>0,'paid_cents'=>0,'balance_cents'=>0,'unassigned_cents'=>0,'by_person'=>[]];
        }
        $serviceFilter=BALANCE_SERVICE_FILTER;
        $amounts=query("SELECT a.company_id,a.user_id,u.display_name,SUM(a.earned) service_cents,SUM(a.paid) paid_cents
            FROM (
                SELECT company_id,user_id,SUM(amount_cents) earned,0 paid FROM time_entries
                WHERE $serviceFilter GROUP BY company_id,user_id
                UNION ALL
                SELECT company_id,recipient_user_id,0,SUM(amount_cents) FROM customer_payments
                WHERE voided_at IS NULL GROUP BY company_id,recipient_user_id
            ) a LEFT JOIN users u ON u.id=a.user_id
            GROUP BY a.company_id,a.user_id,u.display_name ORDER BY u.display_name,a.user_id")->fetchAll();
        foreach ($amounts as $person) {
            $company=&$balances[$person['company_id']];
            $company['service_cents']+=(int)$person['service_cents'];
            $company['paid_cents']+=(int)$person['paid_cents'];
            if ($person['user_id']===null) $company['unassigned_cents']=(int)$person['paid_cents'];
            else $company['by_person'][]=$person;
            unset($company);
        }
        foreach ($balances as &$company) $company['balance_cents']=$company['service_cents']-$company['paid_cents'];
        unset($company);
        return array_values($balances);
    });
}

function portal_balance(array $actor): array
{
    if ($actor['kind']!=='customer') fail('Diese Übersicht ist für Kundenzugänge.',403);
    return transaction(function() use($actor) {
        $companyId=$actor['company_id'];
        $serviceFilter=BALANCE_SERVICE_FILTER;
        $people=query("SELECT u.id,u.display_name,SUM(t.amount_cents) service_cents,0 paid_cents FROM time_entries t
            JOIN users u ON u.id=t.user_id WHERE t.company_id=? AND $serviceFilter
            GROUP BY u.id,u.display_name ORDER BY u.display_name,u.id",[$companyId])->fetchAll(PDO::FETCH_ASSOC | PDO::FETCH_UNIQUE);
        $payments=query('SELECT p.received_on,p.amount_cents,p.recipient_user_id,u.display_name recipient_name FROM customer_payments p
            LEFT JOIN users u ON u.id=p.recipient_user_id
            WHERE p.company_id=? AND p.voided_at IS NULL ORDER BY p.received_on DESC,p.id DESC',[$companyId])->fetchAll();
        $services=array_sum(array_column($people,'service_cents'));
        $paid=array_sum(array_column($payments,'amount_cents'));
        foreach ($payments as &$payment) {
            $recipientId=$payment['recipient_user_id'];
            if ($recipientId!==null) {
                $people[$recipientId] ??= ['display_name'=>$payment['recipient_name'],'service_cents'=>0,'paid_cents'=>0];
                $people[$recipientId]['paid_cents']+=(int)$payment['amount_cents'];
            }
            unset($payment['recipient_user_id']);
        }
        unset($payment);
        return ['service_cents'=>$services,'paid_cents'=>$paid,'balance_cents'=>$services-$paid,'by_person'=>array_values($people),'payments'=>$payments];
    });
}

function customer_payments(array $actor,array $input): array
{
    require_permission($actor,'finance.view');
    $company=company_record(integer($input['company_id'] ?? null,'Kunde'));
    $payments=query('SELECT p.id,p.received_on,p.amount_cents,p.note,p.voided_at,p.recipient_user_id,u.display_name recipient_name FROM customer_payments p LEFT JOIN users u ON u.id=p.recipient_user_id WHERE p.company_id=? ORDER BY p.received_on DESC,p.id DESC',[$company['id']])->fetchAll();
    return ['company'=>$company,'payments'=>$payments];
}

function save_payment(array $actor,array $input): array
{
    return mutate($actor,function($actor) use($input) {
        require_permission($actor,'billing.finalize');
        require_permission($actor,'finance.view');
        return idempotent($actor,$input,function() use($actor,$input) {
            $company=company_record(integer($input['company_id'] ?? null,'Kunde'));
            $date=valid_date($input['received_on'] ?? null,'Zahlungsdatum');
            if ($date>today()) fail('Ein erhaltener Betrag kann nicht in der Zukunft liegen.');
            $amount=cents($input['amount'] ?? '');
            if ($amount===0) fail('Bitte einen Betrag größer als null eingeben.');
            $note=text_value($input['note'] ?? null,'Notiz',500);
            $recipient=$input['recipient_user_id'] ?? '';
            $recipientId=$recipient==='' ? null : integer($recipient,'Zuordnung');
            if ($recipientId!==null && !row("SELECT id FROM users WHERE id=? AND (kind='internal' OR EXISTS (SELECT 1 FROM time_entries WHERE user_id=users.id))",[$recipientId])) fail('Bitte ein Teammitglied auswählen.');
            query('INSERT INTO customer_payments(company_id,received_on,amount_cents,note,created_by,recipient_user_id) VALUES(?,?,?,?,?,?)',[$company['id'],$date,$amount,$note,$actor['id'],$recipientId]);
            $id=(int)db()->lastInsertId();
            audit((int)$actor['id'],'payment.created','customer_payment',$id,null,row('SELECT * FROM customer_payments WHERE id=?',[$id]));
            return ['ok'=>true,'id'=>$id];
        });
    });
}

function void_payment(array $actor,array $input): array
{
    return mutate($actor,function($actor) use($input) {
        require_permission($actor,'billing.finalize');
        require_permission($actor,'finance.view');
        $id=integer($input['id'] ?? null,'Zahlung');
        $reason=text_value($input['reason'] ?? null,'Stornogrund',500);
        $payment=row('SELECT * FROM customer_payments WHERE id=?',[$id]) ?? fail('Zahlung nicht gefunden.',404);
        if ($payment['voided_at']!==null) return ['ok'=>true];
        query('UPDATE customer_payments SET voided_at=UTC_TIMESTAMP() WHERE id=?',[$id]);
        audit((int)$actor['id'],'payment.voided','customer_payment',$id,$payment,row('SELECT * FROM customer_payments WHERE id=?',[$id]),$reason);
        return ['ok'=>true];
    });
}

<?php
declare(strict_types=1);

function customer_balances(array $actor): array
{
    require_permission($actor,'finance.view');
    return query("SELECT c.id,c.name,c.active,
        COALESCE(t.total_cents,0) service_cents,COALESCE(p.total_cents,0) paid_cents,
        CAST(COALESCE(t.total_cents,0) AS SIGNED)-CAST(COALESCE(p.total_cents,0) AS SIGNED) balance_cents
        FROM companies c
        LEFT JOIN (
            SELECT company_id,SUM(amount_cents) total_cents FROM time_entries
            WHERE deleted_at IS NULL AND billable=1 AND status IN ('released','billed') GROUP BY company_id
        ) t ON t.company_id=c.id
        LEFT JOIN (
            SELECT company_id,SUM(amount_cents) total_cents FROM customer_payments
            WHERE voided_at IS NULL GROUP BY company_id
        ) p ON p.company_id=c.id
        ORDER BY c.active DESC,c.name,c.id")->fetchAll();
}

function customer_payments(array $actor,array $input): array
{
    require_permission($actor,'finance.view');
    $company=company_record(integer($input['company_id'] ?? null,'Kunde'));
    $payments=query('SELECT id,received_on,amount_cents,note,voided_at FROM customer_payments WHERE company_id=? ORDER BY received_on DESC,id DESC',[$company['id']])->fetchAll();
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
            query('INSERT INTO customer_payments(company_id,received_on,amount_cents,note,created_by) VALUES(?,?,?,?,?)',[$company['id'],$date,$amount,$note,$actor['id']]);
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

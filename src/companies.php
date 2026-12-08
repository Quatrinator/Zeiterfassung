<?php
declare(strict_types=1);

function companies(array $actor): array
{
    require_internal($actor);
    return query('SELECT id,name,active,version FROM companies ORDER BY active DESC,name,id')->fetchAll();
}

function company_record(int $id): array
{
    return row('SELECT id,name,active,version FROM companies WHERE id=?',[$id]) ?? fail('Kunde nicht gefunden.',404);
}

function booking_company_id(mixed $value, ?int $existingId = null): int
{
    $id=integer($value,'Kunde');
    $company=company_record($id);
    if (!$company['active'] && $id!==$existingId) fail('Dieser Kunde ist archiviert. Bitte einen aktiven Kunden auswählen.',409);
    return $id;
}

function save_company(array $actor,array $input): array
{
    return mutate($actor,function($actor) use($input) {
        require_admin($actor);
        $id=isset($input['id']) ? integer($input['id'],'Kunde') : null;
        $old=$id ? company_record($id) : null;
        if ($old) check_version($old,$input['version'] ?? null);
        $name=text_value($input['name'] ?? null,'Kundenname',150);
        if (row('SELECT id FROM companies WHERE name=? AND id<>?',[$name,$id ?? 0])) fail('Diesen Kundennamen gibt es bereits.');
        $active=bool_value($input['active'] ?? true);
        if ($old) {
            query('UPDATE companies SET name=?,active=?,version=version+1 WHERE id=?',[$name,(int)$active,$id]);
        } else {
            // mutate() holds the installation-wide lock. Keep the existing primary key and its foreign keys intact.
            $id=(int)query('SELECT MAX(id)+1 FROM companies')->fetchColumn();
            query('INSERT INTO companies(id,name,active) VALUES(?,?,?)',[$id,$name,(int)$active]);
        }
        audit((int)$actor['id'],$old?'company.updated':'company.created','company',$id,$old,company_record($id));
        return ['ok'=>true,'id'=>$id];
    });
}

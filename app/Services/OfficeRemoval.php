<?php
namespace App\Services;

use PDO;

final class OfficeRemoval
{
    public static function remove(PDO $db, array $ids): array
    {
        $ids = array_unique(array_filter(array_map('intval',$ids),fn($id)=>$id>0));
        sort($ids);
        $deleted = 0;
        $kept = [];
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT name FROM offices WHERE id=? FOR UPDATE');
            $delete = $db->prepare('DELETE FROM offices WHERE id=?');
            // Several historic office references have no foreign key.
            $columns = $db->query("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME REGEXP '(^|_)office_id$'")->fetchAll(PDO::FETCH_NUM);
            if (!$columns) throw new \RuntimeException('Could not check office references.');
            $tests = [];
            foreach ($columns as [$table,$column]) {
                if (!preg_match('/^\w+$/D',$table) || !preg_match('/^\w+$/D',$column)) continue;
                $tests[] = "EXISTS(SELECT 1 FROM `$table` WHERE `$column`=?)";
            }
            $tests[] = "EXISTS(SELECT 1 FROM route_stops s JOIN pickup_points p ON p.id=s.pickup_point_id
                JOIN offices o ON o.name=p.name WHERE o.id=?)";
            $used = $db->prepare('SELECT '.implode(' OR ', $tests));
            foreach ($ids as $id) {
                $lock->execute([$id]);
                $name = $lock->fetchColumn();
                if ($name === false) continue;
                $used->execute(array_fill(0,count($tests),$id));
                if ($used->fetchColumn()) {
                    $kept[] = $name;
                    continue;
                }
                $delete->execute([$id]);
                $deleted += $delete->rowCount();
            }
            $db->commit();
            return [$deleted,$kept];
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}

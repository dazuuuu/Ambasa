<?php
namespace App\Services;

use DomainException;
use PDO;
use PDOException;

final class ManagementAccount
{
    public const TYPES = ['superadmin','admin','manager'];

    public static function contact(string $name, string $email, string $phone): array
    {
        $name=trim($name);
        $email=trim($email);
        $phone=Sms::normalizePhone($phone);
        if ($name==='' || mb_strlen($name)>100) throw new DomainException('Enter a full name up to 100 characters.');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>150) throw new DomainException('Enter a valid login email.');
        if (!preg_match('/^254[17][0-9]{8}$/D',$phone)) throw new DomainException('Enter a valid Kenyan mobile number for SMS verification.');
        return [$name,$email,$phone];
    }

    public static function message(string $type, string $temporary): string
    {
        $path = $type==='superadmin' ? '/admin/superadmin' : '/admin';
        return "Ambasa Liner ".ucfirst($type)." login https://ambasaliners.com$path\nUse your email and temporary password $temporary. Verify by SMS and set a new password.";
    }

    public static function create(PDO $db, string $type, array $input, callable $send): bool
    {
        if (!in_array($type,self::TYPES,true)) throw new DomainException('Choose an account type.');
        [$name,$email,$phone]=self::contact($input['name']??'',$input['email']??'',$input['phone']??'');
        $temporary=bin2hex(random_bytes(9));
        $role=$type==='superadmin' ? 'superadmin' : 'admin';
        $permissions=$type==='superadmin' ? null : 'dashboard,analytics,reports,customers,mark_departed';
        try {
            $db->prepare('INSERT INTO admin_users
                (name,email,phone,password_hash,must_change_password,role,account_type,permissions)
                VALUES (?,?,?,?,1,?,?,?)')->execute([$name,$email,$phone,password_hash($temporary,PASSWORD_BCRYPT),$role,$type,$permissions]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1]??null)!==1062) throw $e;
            throw new DomainException('That login email already has an account.');
        }
        return $send($phone,self::message($type,$temporary));
    }
}

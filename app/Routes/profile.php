<?php
use App\Core\Database;
use App\Core\View;

$profilePage = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $db = Database::connection();
    $id = (int)$_SESSION['admin_id'];
    $q = $db->prepare("SELECT u.name,u.account_type,u.photo_path,o.name office FROM admin_users u
        LEFT JOIN offices o ON o.id=u.office_id WHERE u.id=? AND u.status='active'");
    $q->execute([$id]);
    $profile = $q->fetch();
    if (!$profile) {
        http_response_code(403);
        exit('Account unavailable.');
    }
    $error = null;
    if ($request->isPost()) {
        if (!csrf_verify($request->body['_token'] ?? null)) {
            http_response_code(419);
            exit('Session expired.');
        }
        $file = $_FILES['photo'] ?? null;
        $info = $file && $file['error']===UPLOAD_ERR_OK && $file['size']<=3145728 && is_uploaded_file($file['tmp_name'])
            ? @getimagesize($file['tmp_name']) : false;
        $image = $info && $info[0]*$info[1]<=16000000 && in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)
            ? @imagecreatefromstring(file_get_contents($file['tmp_name'])) : false;
        if (!$image) {
            $error = 'Choose a valid JPG, PNG or WebP up to 3 MB and 16 megapixels.';
        } else {
            $size = min($info[0],$info[1]);
            $square = imagecreatetruecolor(320,320);
            imagefill($square,0,0,imagecolorallocate($square,255,255,255));
            imagecopyresampled($square,$image,0,0,intdiv($info[0]-$size,2),intdiv($info[1]-$size,2),320,320,$size,$size);
            $dir = BASE_PATH.'/storage/uploads/photos/';
            $name = 'avatar_'.$id.'_'.bin2hex(random_bytes(12)).'.jpg';
            if ((!is_dir($dir) && !@mkdir($dir,0755,true) && !is_dir($dir)) || !@imagejpeg($square,$dir.$name,90)) {
                $error = 'Unable to save your picture. Please try again.';
            } else {
                $db->prepare('UPDATE admin_users SET photo_path=? WHERE id=?')->execute([$name,$id]);
                if (preg_match('/^avatar_'.$id.'_[a-f0-9]{24}\.jpg$/D',$profile['photo_path'] ?? '')) {
                    @unlink($dir.$profile['photo_path']);
                }
                header('Location: /admin/profile?saved=1',true,303);
                exit;
            }
        }
    }
    return View::render('admin/profile',compact('profile','error')+[
        'adminName'=>$profile['name'],'pageTitle'=>'My profile','activeNav'=>'profile',
    ],'admin');
};
$router->get('/admin/profile',$profilePage);
$router->post('/admin/profile',$profilePage);
$router->get('/admin/profile/photo',function () use ($requireAdmin) {
    $requireAdmin();
    $q = Database::connection()->prepare("SELECT photo_path FROM admin_users WHERE id=? AND status='active'");
    $q->execute([$_SESSION['admin_id']]);
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    ambasa_serve_photo(basename((string)$q->fetchColumn()));
});

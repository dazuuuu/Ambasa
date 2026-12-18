<?php
use App\Core\Database;
use App\Core\View;
use App\Services\PassengerSms;
use App\Services\Sms;
use App\Services\ExpenseLedger;

$passengerSms = function ($request) use ($requirePermission) {
    $requirePermission('customers');
    $db=Database::connection();
    $actor=(int)$_SESSION['admin_id'];
    try {
        $scope=PassengerSms::scope($db,$actor);
    } catch (DomainException $error) {
        http_response_code(403);
        exit($error->getMessage());
    }
    $key='passenger_sms_'.$actor;
    $job=$_SESSION[$key] ?? null;
    if ($job && ($job['scope']!==$scope || $job['expires']<time())) {
        unset($_SESSION[$key]);
        $job=null;
    }
    $error=null;
    $form=$request->body;
    if ($request->isPost()) {
        if (!csrf_verify($form['_token'] ?? null)) {
            http_response_code(419);
            exit('Session expired.');
        }
        $action=$form['action'] ?? '';
        if ($action!=='preview' && (!$job || !hash_equals($job['token'],(string)($form['token'] ?? '')))) {
            http_response_code(409);
            exit('This preview expired. Reload the page.');
        }
        try {
            if ($action==='preview' && !$job) {
                $audience=PassengerSms::preview($db,$actor,$form);
                if (!$audience['numbers']) throw new DomainException('No matching passengers with usable phone numbers.');
                $_SESSION[$key]=$audience+['token'=>bin2hex(random_bytes(24)),'expires'=>time()+900,
                    'state'=>'preview','cursor'=>0,'accepted'=>0];
            } elseif ($action==='confirm' && $job['state']==='preview') {
                if (!Sms::isConfigured()) throw new DomainException('SMS is unavailable. Check the gateway settings.');
                $fresh=PassengerSms::preview($db,$actor,['audience'=>$job['mode']]+$job);
                if ($fresh['numbers']!==$job['numbers'] || $fresh['label']!==$job['label']) {
                    $form=['audience'=>$job['mode']]+$job;
                    unset($_SESSION[$key]);
                    $job=null;
                    throw new DomainException('The audience changed. Preview again before sending.');
                }
                $_SESSION[$key]['state']='sending';
            } elseif ($action==='next' && $job['state']==='sending') {
                // The session lock and expected position serialize concurrent tabs and prevent replay.
                if ((int)($form['cursor'] ?? -1)===$job['cursor']) {
                    $ok=Sms::send($job['numbers'][$job['cursor']],$job['message']);
                    $job['accepted']+=(int)$ok;
                    $job['cursor']++;
                    if ($job['cursor']===count($job['numbers'])) $job['state']='done';
                    $job['expires']=time()+3600;
                    $_SESSION[$key]=$job;
                }
                header('Content-Type: application/json');
                echo json_encode(array_intersect_key($job,array_flip(['cursor','accepted','state'])));
                exit;
            } elseif ($action==='edit' && $job['state']==='preview') {
                $form=['audience'=>$job['mode']]+$job;
                unset($_SESSION[$key]);
                $job=null;
            } elseif ($action==='clear') {
                unset($_SESSION[$key]);
            } else {
                throw new DomainException('This request is no longer current. Reload the page.');
            }
            if ($action!=='edit') {
                header('Location: /admin/passenger-sms',true,303);
                exit;
            }
        } catch (DomainException $problem) {
            $error=$problem->getMessage();
        }
    }
    $q=$db->prepare('SELECT id,name,main_location FROM offices WHERE ?=0 OR id=? ORDER BY main_location,name');
    $q->execute([$scope,$scope]);
    return View::render('admin/passenger-sms',compact('scope','form','job','error')+[
        'offices'=>$q->fetchAll(),'today'=>ExpenseLedger::today(),'pageTitle'=>'Passenger SMS',
        'activeNav'=>'passenger-sms','adminName'=>$_SESSION['admin_name'] ?? 'Admin',
    ],'admin');
};
$router->get('/admin/passenger-sms',$passengerSms);
$router->post('/admin/passenger-sms',$passengerSms);

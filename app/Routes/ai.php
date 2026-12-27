<?php
use App\AI\{Assistant,Context,RateLimit,Tools};
use App\Core\{Application,Database};

$router->post('/admin/ai/chat', function () {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $respond = static function (array $data,int $status=200): null {
        http_response_code($status);
        echo json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        return null;
    };
    if (!Application::config('ai.enabled')) return $respond(['error'=>'Ambasa AI is disabled.'],503);
    if (empty($_SESSION['admin_id']) || !empty($_SESSION['admin_otp_pending']) ||
        !empty($_SESSION['admin_must_change_password'])) return $respond(['error'=>'Sign in to your own staff account.'],401);
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || !csrf_verify($token)) return $respond(['error'=>'Your session has expired. Refresh and try again.'],403);
    try {
        $db=Database::connection();
        $user=Context::fromSession($db,$_SESSION);
    } catch (\DomainException $error) {
        return $respond(['error'=>$error->getMessage()],403);
    } catch (\Throwable $error) {
        return $respond(['error'=>'The operational database is temporarily unavailable.'],503);
    }
    $raw=file_get_contents('php://input',false,null,0,12001);
    if (strlen($raw)>12000) return $respond(['error'=>'Request is too large.'],413);
    $body=json_decode($raw,true);
    if (!is_array($body)) return $respond(['error'=>'Invalid request.'],400);
    $key=$user->key();
    $state=&$_SESSION['ambasa_ai'];
    if (!is_array($state ?? null) || ($state['owner'] ?? '')!==$key || ($state['updated'] ?? 0)<time()-86400) {
        $state=['owner'=>$key,'history'=>[],'updated'=>time(),'rate'=>[]];
    }
    $operation=$body['operation'] ?? 'message';
    if ($operation==='history') {
        $pending = $state['pending'] ?? null;
        $confirmation = $pending && $pending['expires']>=time() ? ['token'=>$pending['token'],'summary'=>$pending['summary'],'form'=>$pending['form'] ?? null] : null;
        return $respond(['history'=>$state['history'],'configured'=>(bool)Application::config('ai.api_key'),'confirmation'=>$confirmation]);
    }
    if ($operation==='clear') {
        $state['history']=[];
        unset($state['pending']);
        return $respond(['history'=>[]]);
    }
    $state['rate']=array_values(array_filter($state['rate'],static fn($time)=>$time>time()-60));
    try {
        if (count($state['rate'])>=12 || !RateLimit::allow($db,$user)) return $respond(['error'=>'Too many requests. Please wait a minute.'],429);
    } catch (\Throwable $error) {
        return $respond(['error'=>'The assistant is temporarily unavailable. Please try again.'],503);
    }
    $state['rate'][]=time();
    $state['updated']=time();
    $tools=new Tools($db,$user);
    \App\Services\ActivityLog::record($db,$user->id,null,$user->type,'POST','/admin/ai/chat',is_string($operation)?mb_substr($operation,0,30):'invalid');
    try {
        if ($operation==='confirm' || $operation==='cancel') {
            $pending=$state['pending'] ?? null;
            if (!$pending || $pending['expires']<time() || !is_string($body['confirmation'] ?? null) || !hash_equals($pending['token'],$body['confirmation'])) return $respond(['error'=>'Confirmation expired. Request the operation again.'],409);
            unset($state['pending']);
            $form=$body['form'] ?? [];
            if (!is_array($form)) return $respond(['error'=>'Invalid action form.'],422);
            $result=$operation==='confirm' ? $tools->confirm($pending,$form) : ['message'=>'Action cancelled.'];
            $answer=$result['message'];
            $reply=['answer'=>$answer,'link'=>$result['link'] ?? null,'result_status'=>!empty($result['success'])?'completed':'cancelled'];
        } elseif ($operation==='message') {
            $message=$body['message'] ?? null;
            if (!is_string($message) || !trim($message) || mb_strlen($message)>2000) return $respond(['error'=>'Enter a message of up to 2,000 characters.'],422);
            unset($state['pending']);
            $history=$state['history'];
            $state['history'][]=['role'=>'user','content'=>trim($message)];
            $state['history']=array_slice($state['history'],-24);
            $reply=(new Assistant($user,$tools,Application::config('ai')))->reply(trim($message),$history);
            if (isset($reply['pending'])) {
                $pending=$reply['pending'] + ['token'=>bin2hex(random_bytes(24)),'expires'=>time()+300];
                $state['pending']=$pending;
                $reply['confirmation']=['token'=>$pending['token'],'summary'=>$pending['summary'],'form'=>$pending['form'] ?? null];
                unset($reply['pending']);
            }
        } else return $respond(['error'=>'Invalid operation.'],400);
        $state['history'][]=['role'=>'assistant','content'=>$reply['answer'],'sources'=>$reply['sources'] ?? [],'link'=>$reply['link'] ?? null,'link_label'=>$reply['link_label'] ?? null,'result_status'=>$reply['result_status'] ?? null];
        $state['history']=array_slice($state['history'],-24);
        return $respond($reply);
    } catch (\DomainException $error) {
        return $respond(['error'=>$error->getMessage()],422);
    } catch (\Throwable $error) {
        error_log('Ambasa AI request failed: '.get_class($error));
        return $respond(['error'=>'Ambasa AI could not finish the request. Please try again. Your conversation is preserved.'],503);
    }
});

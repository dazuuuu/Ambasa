<?php
namespace App\AI;

// Despite the class name (kept so Assistant.php needs no changes), this talks
// to an OpenAI-*compatible Chat Completions* endpoint, not OpenAI's own
// Responses API — the default provider is Groq's free tier, which only
// implements Chat Completions. next()'s contract (instructions/input/tools in,
// {text,calls,items} out, in Responses-shaped items) is unchanged so the
// round-trip loop in Assistant::reply() works unmodified; the translation to
// and from Chat Completions messages happens entirely inside this class.
final class OpenAIProvider
{
    public function __construct(private array $config, private ?\Closure $transport = null) {}

    public function next(string $instructions,array $input,array $tools,int $timeout,bool $first): array
    {
        $endpoint=$this->config['endpoint'] ?? 'https://api.groq.com/openai/v1/chat/completions';
        if (!str_starts_with($endpoint,'https://')) throw new ProviderUnavailable('AI provider configuration is unavailable.');
        $payload=[
            'model'=>$this->config['model'],
            'messages'=>$this->buildMessages($instructions,$input),
            'tools'=>$this->translateTools($tools),
            'tool_choice'=>$tools?($first?'required':'auto'):'none',
            'temperature'=>0,
            'max_tokens'=>2500,
        ];
        if ($this->transport) {
            $response=($this->transport)($payload);
        } else {
            $curl=curl_init($endpoint);
            curl_setopt_array($curl,[
                CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>min(8,$timeout),CURLOPT_TIMEOUT=>$timeout,
                CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$this->config['api_key']],
                CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),
            ]);
            $body=curl_exec($curl);
            $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
            unset($curl);
            if ($status<200 || $status>=300 || !is_string($body)) {
                $parsed=is_string($body)?json_decode($body,true):null;
                $code=$parsed['error']['code'] ?? '';
                throw new ProviderUnavailable(match(true) {
                    in_array($code,['insufficient_quota','rate_limit_exceeded'],true) && $status===429=>'The AI provider is temporarily rate limited.',
                    $status===401 || $status===403=>'AI provider authorization needs administrator attention.',
                    $status===429=>'The AI provider is temporarily rate limited.',
                    default=>'The AI provider is temporarily unavailable.',
                });
            }
            try {
                $response=json_decode($body,true,64,JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new ProviderUnavailable('The AI provider returned an incomplete response.');
            }
        }
        $choice=$response['choices'][0] ?? null;
        if (!is_array($response) || !is_array($choice) || !is_array($choice['message'] ?? null)) {
            throw new ProviderUnavailable('The AI provider did not finish the request.');
        }
        if (($choice['finish_reason'] ?? '')==='content_filter') throw new ProviderUnavailable('The AI provider could not complete this request.');
        $message=$choice['message'];
        $calls=[];
        $items=[];
        if (!empty($message['tool_calls']) && is_array($message['tool_calls'])) {
            foreach ($message['tool_calls'] as $toolCall) {
                if (!is_array($toolCall) || !is_string($toolCall['id'] ?? null) ||
                    !is_string($toolCall['function']['name'] ?? null) || !is_string($toolCall['function']['arguments'] ?? null)) {
                    throw new ProviderUnavailable('The AI provider returned an invalid operation request.');
                }
                $call=['call_id'=>$toolCall['id'],'name'=>$toolCall['function']['name'],'arguments'=>$toolCall['function']['arguments']];
                $calls[]=$call;
                $items[]=['type'=>'function_call']+$call;
            }
        }
        $text='';
        if (is_string($message['content'] ?? null)) {
            $text=trim($message['content']);
            if (!$calls && $text!=='') $items[]=['role'=>'assistant','content'=>$text];
        }
        return ['text'=>$text,'calls'=>$calls,'items'=>$items];
    }

    // Converts the Responses-shaped $input history (user/assistant text turns,
    // plus function_call / function_call_output items Assistant::reply() keeps
    // appending every round) into a Chat Completions messages array. Reasoning
    // items have no Chat Completions equivalent and are dropped.
    private function buildMessages(string $instructions,array $input): array
    {
        $messages=[['role'=>'system','content'=>$instructions]];
        foreach ($input as $item) {
            if (isset($item['role']) && in_array($item['role'],['user','assistant'],true) && is_string($item['content'] ?? null)) {
                $messages[]=['role'=>$item['role'],'content'=>$item['content']];
                continue;
            }
            $type=$item['type'] ?? '';
            if ($type==='function_call') {
                $messages[]=['role'=>'assistant','content'=>null,'tool_calls'=>[[
                    'id'=>$item['call_id'],'type'=>'function',
                    'function'=>['name'=>$item['name'],'arguments'=>$item['arguments']],
                ]]];
            } elseif ($type==='function_call_output') {
                $messages[]=['role'=>'tool','tool_call_id'=>$item['call_id'],'content'=>(string)$item['output']];
            }
        }
        return $messages;
    }

    private function translateTools(array $tools): array
    {
        $out=[];
        foreach ($tools as $tool) {
            if (($tool['type'] ?? '')!=='function') continue;
            $out[]=['type'=>'function','function'=>[
                'name'=>$tool['name'],
                'description'=>$tool['description'] ?? '',
                'parameters'=>$tool['parameters'] ?? ['type'=>'object','properties'=>new \stdClass()],
            ]];
        }
        return $out;
    }
}

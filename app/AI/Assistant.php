<?php
namespace App\AI;

use DateTimeImmutable;
use DomainException;

final class Assistant
{
    public function __construct(private Context $user, private Tools $tools, private array $config, private ?\Closure $transport = null) {}

    public function reply(string $message,array $history): array
    {
        if ($this->user->type==='frontdesk' && preg_match('/\b(company(?:[- ]wide)?|all offices|all staff|all tellers|office totals|branch totals|other (?:staff|tellers?|accounts))\b/i',$message)) {
            return ['answer'=>'Frontdesk chat can help you review your own bookings, parcels, sales and daily handover. Office and company reports require a management account.','mode'=>'guidance'];
        }
        if (preg_match('/^(?:show (?:me )?)?(?:available operations|what can i do|what can you do)[?.! ]*$/i',trim($message))) {
            $commands=[
                'create_booking'=>'Create booking trip 123 seat 4',
                'register_parcel'=>'Register parcel trip 123',
                'transfer_seat'=>'Transfer ticket ABC123 to seat 4',
                'record_expense'=>'Record expense: Fuel; Office delivery; 500',
                'review_expense'=>'Approve expense 123',
                'review_payment'=>'Approve payment ABC123',
                'collect_sales'=>'Collect sales 123 '.date('Y-m-d'),
                'send_notification'=>'Send notification to '.($this->user->superadmin?'all staff':'my office').': Your message',
            ];
            $commands=array_intersect_key($commands,$this->tools->definitions());
            return ['answer'=>$commands ? "Use a command below with your actual trip, record or seller details. Review the preview before confirming.\n- ".implode("\n- ",array_values($commands)) : 'Your account can look up its authorized records and request workflow guidance. Changes are available through your assigned dashboard screens.','mode'=>'guidance'];
        }
        $workflow=Guidance::resolve($this->user,$message);
        if ($workflow!==null) return $workflow+['mode'=>'guidance'];
        // Unambiguous financial collection queries and explicit collection
        // commands must use the same report/service as the dashboard.
        if (!Guidance::isInstructional($message) && $this->isCollectionQuery($message)) {
            return $this->local($message,$history)+['mode'=>'verified'];
        }
        if (preg_match('/^\s*(?:hello|hi|hey|habari|sasa)[!. ]*$/i',$message)) return $this->clarification('general');
        if (empty($this->config['api_key'])) return $this->local($message,$history)+['mode'=>'local'];

        $instructions="You are Ambasa AI, an operational assistant for Ambasa Liner. Today is ".date('Y-m-d').
            " in Africa/Nairobi. The authenticated account type is ".$this->user->type.". Select the authorized function that matches the user's actual request. ".
            "Use verified_workflow for navigation and instructions, live data tools for record questions, and clarify_request when the operation or required inputs are uncertain. ".
            "Daily staff collections, passenger fare collection and parcel pickup are distinct. Sales dates and travel dates are distinct. ".
            "Never invent a route, record, amount or permission. Supply exact references only when provided or returned by an authorized tool. ".
            "Never ask for personal ID numbers or contact details in chat; booking and parcel forms collect them privately. ".
            "An action tool only PREPARES a proposed operation. Never infer consent or claim completion. The server displays verified results and confirmation. ".
            "The user may use English, Kiswahili or mixed language. Government identity numbers, credentials, tokens and phone numbers should never be requested. ".
            "For guidance choose only an operation from the verified_workflow enum. If ambiguous use clarify_request. ".
            "After live tools, complete the turn when you have enough evidence; the application renders verified summaries.";

        $instructional=Guidance::isInstructional($message);
        $readOnly=(bool)preg_match('/^\s*(?:please\s+)?(?:how (?:many|much|long)|which|what (?:is|are|was|were)|show|list|find|check|tell me|display|compare|analyse|analyze)\b/i',$message);
        $allowActions=!$instructional && !$readOnly && preg_match('/\b(create|book|register|record|submit|send|approve|reject|transfer|switch|swap|collect|add|weka|sajili|hamisha|idhinisha|kusanya)\w*\b/i',$message);
        $schemas=$instructional?[]:$this->tools->schema((bool)$allowActions);
        $entries=Guidance::entries($this->user);
        if ($entries && !$readOnly) $schemas[]=['type'=>'function','name'=>'verified_workflow','description'=>'Select the exact authorized workflow for instructions or navigation. Use only if the user asks how or where to do something.',
            'strict'=>true,'parameters'=>['type'=>'object','properties'=>['operation'=>['type'=>'string','enum'=>array_keys($entries)]],
            'required'=>['operation'],'additionalProperties'=>false]];
        $schemas[]=['type'=>'function','name'=>'clarify_request','description'=>'Ask the user to choose the intended operation or provide the missing operational identifier. Do not guess.',
            'strict'=>true,'parameters'=>['type'=>'object','properties'=>['reason'=>['type'=>'string','enum'=>['general','collection','booking','parcel','trip','expense','sales','permission','unsupported']]],
            'required'=>['reason'],'additionalProperties'=>false]];

        $input=[];
        foreach (array_slice($history,-12) as $item) {
            if (!in_array($item['role'],['user','assistant'],true)) continue;
            $content=$item['content'];
            if ($item['role']==='assistant' && !empty($item['sources'])) {
                $content.="\nHistorical tool results (refresh for current status): ".mb_substr(json_encode($this->providerData($item['sources']),JSON_INVALID_UTF8_SUBSTITUTE),0,12000);
            }
            $input[]=['role'=>$item['role'],'content'=>$this->redactMessage($content)];
        }
        $input[]=['role'=>'user','content'=>$this->redactMessage($message)];
        $sources=[];
        $model=new OpenAIProvider($this->config,$this->transport);
        $deadline=microtime(true)+45;
        $callCount=0;
        $lastError=null;
        for ($round=0;$round<4;$round++) {
            $remaining=(int)ceil($deadline-microtime(true));
            if ($remaining<=0) break;
            try {
                $result=$model->next($instructions,$input,$schemas,min(30,$remaining),$round===0);
            } catch (ProviderUnavailable $error) {
                if ($sources) return $this->verifiedResults($sources,$history,'local',$error->getMessage());
                $fallback=$this->local($message,$history);
                $fallback['answer']=$error->getMessage()." Live operational tools are available in local mode.\n\n".$fallback['answer'];
                return $fallback+['mode'=>'local'];
            }
            if (!$result['calls']) {
                if ($sources) return $this->verifiedResults($sources,$history,'provider');
                if ($lastError) return ['answer'=>$lastError,'mode'=>'provider'];
                return $this->clarification('general');
            }
            array_push($input,...$result['items']);
            foreach ($result['calls'] as $call) {
                if (++$callCount>5) break 2;
                $name=$call['name'];
                try {
                    if (!in_array($name,array_column($schemas,'name'),true)) throw new DomainException('That operation is unavailable for your account or request.');
                    $args=json_decode($call['arguments'],true,16,JSON_THROW_ON_ERROR);
                    if (!is_array($args) || array_is_list($args) && $args!==[]) throw new DomainException('Invalid operation arguments.');
                    $args=array_filter($args,static fn($value)=>$value!==null);
                    if ($name==='verified_workflow') {
                        if (!is_string($args['operation'] ?? null) || array_keys($args)!==['operation']) throw new DomainException('Choose an authorized workflow.');
                        return Guidance::answer($this->user,$args['operation'])+['mode'=>'guidance'];
                    }
                    if ($name==='clarify_request') {
                        if ($sources) return $this->verifiedResults($sources,$history,'provider');
                        return $this->clarification(is_string($args['reason'] ?? null)?$args['reason']:'general');
                    }
                    $data=$this->tools->run($name,$args);
                    if (!empty($data['confirmation_required'])) {
                        return ['answer'=>'Please review this proposed action before confirming.','pending'=>$data,'sources'=>$sources,'mode'=>'provider'];
                    }
                    $sources[]=['tool'=>$name,'data'=>$data];
                } catch (DomainException $error) {
                    $lastError=$error->getMessage();
                    $data=['error'=>$lastError];
                } catch (\Throwable $error) {
                    $lastError='The operational query could not be completed. Check the details and try again.';
                    $data=['error'=>$lastError];
                }
                $input[]=['type'=>'function_call_output','call_id'=>$call['call_id'],'output'=>json_encode($this->providerData($data),JSON_INVALID_UTF8_SUBSTITUTE)];
            }
        }
        if ($sources) return $this->verifiedResults($sources,$history,'provider');
        return ['answer'=>$lastError ?? 'I could not identify the exact operation. Please specify the screen or record you need.','mode'=>'provider'];
    }

    private function isCollectionQuery(string $message): bool
    {
        return (bool)preg_match('/\b(daily collections?|sales collection|cash collection|daily handover|uncollected|handed over|money to collect|collect sales|funds were collected|makusanyo)\b/i',$message);
    }

    private function redactMessage(string $message): string
    {
        $message=preg_replace('/\bsk-(?:proj-)?[A-Za-z0-9_-]{10,}\b/','[private credential]',$message);
        return preg_replace('/(?<![A-Za-z0-9])(?:\+?254[17]\d{8}|0[17]\d{8})(?![A-Za-z0-9])/','[private phone]',$message);
    }

    private function clarification(string $reason): array
    {
        return ['answer'=>match($reason) {
            'collection'=>'Which collection do you mean: daily staff sales handover, outstanding passenger fare, or recipient parcel pickup?',
            'booking'=>'Please provide the receipt or PNR for an existing booking, or the trip ID and available seat for a new booking. Enter passenger identity and contact details only in the private form.',
            'parcel'=>'Please provide the tracking code for an existing parcel, or the trip ID if registering a new parcel.',
            'trip'=>'Which travel date or trip ID should I check?',
            'expense'=>'Are you submitting an expense or reviewing an existing expense? For review, provide the expense ID and intended decision.',
            'sales'=>'Which sales date or date range should I check?',
            'permission'=>'That operation may require a different authorized role. Please specify the workflow you need.',
            'unsupported'=>'I cannot identify a verified application workflow for that request. Please tell me the page, record or operation you need.',
            default=>'I can help with authorized bookings, trips, parcels, sales, payments, expenses and daily collections. Which operation or record would you like to check?',
        },'mode'=>'guidance'];
    }

    private function verifiedResults(array $sources,array $history,string $mode,?string $notice=null): array
    {
        $summaries=[];
        foreach ($sources as $source) $summaries[]=$this->summary($source['tool'],$source['data']);
        $reply=['answer'=>($notice?$notice."\n\n":'').implode("\n\n",array_unique($summaries)),'sources'=>$sources,'mode'=>$mode];
        if (count($sources)===2 && $sources[0]['tool']===$sources[1]['tool'] && in_array($sources[0]['tool'],['sales','finance'],true)) {
            $metric=$sources[0]['tool']==='sales'?'sales':'gross';
            $a=$sources[0]['data']; $b=$sources[1]['data'];
            if ($a['from']!==$b['from']) {
                if ($a['from']>$b['from']) [$a,$b]=[$b,$a];
                $before=(float)$a['totals'][$metric]; $after=(float)$b['totals'][$metric];
                $reply['answer'].="\n\nChange between the periods: KES ".number_format($after-$before,2).($before!=0?' ('.number_format(($after-$before)/$before*100,1).'%).':'.');
            }
        }
        foreach ($sources as $source) {
            $link=$this->resultLink($source['tool'],$source['data']);
            if ($link) return $reply+$link;
        }
        return $reply;
    }

    private function providerData(array $data): array
    {
        foreach ($data as $key=>$value) {
            if (in_array($key,['passenger_name','sender_name','recipient_name','staff_name','phone','sender_phone','recipient_phone','id_number','token','group_token'],true)) {
                unset($data[$key]);
            } elseif (is_array($value)) $data[$key]=$this->providerData($value);
        }
        return $data;
    }

    private function resultLink(string $name,array $data): ?array
    {
        $date=$data['sale_date'] ?? null;
        if ($name==='sales_collection') {
            if ($this->user->canCollect()) return ['link'=>'/admin/reports?'.http_build_query(['tab'=>'sales_collection','sale_date'=>$date]),'link_label'=>'Open Sales Collection'];
            if ($this->user->canUseFrontdeskReport('my_sales')) return ['link'=>'/admin/reports?'.http_build_query(['tab'=>'sales','from'=>$date,'to'=>$date]),'link_label'=>'Open Overall sales'];
        }
        if ($name==='sales' && $this->user->canUseFrontdeskReport('my_sales')) return ['link'=>'/admin/reports?'.http_build_query(['tab'=>'sales','from'=>$data['from'],'to'=>$data['to']]),'link_label'=>'Open Overall sales'];
        if ($name==='sales' && $this->user->canReport()) return ['link'=>'/admin/reports?'.http_build_query(['tab'=>'daily','from'=>$data['from'],'to'=>$data['to']]),'link_label'=>'Open Daily User Sales'];
        if ($name==='finance' && $this->user->canReport()) return ['link'=>'/admin/finances?'.http_build_query(['from'=>$data['from'],'to'=>$data['to']]),'link_label'=>'Open Office Finances'];
        if ($name==='pending_approvals' && $this->user->canSell()) return ['link'=>'/admin/online-approvals','link_label'=>'Open Online Approvals'];
        if ($name==='pending_expenses' && $this->user->canCollect()) return ['link'=>'/admin/reports?'.http_build_query(['tab'=>'expenses','from'=>$data['from'],'to'=>$data['to']]),'link_label'=>'Open Expense history'];
        if ($name==='export_report') {
            $label = $data['format']==='excel' ? 'Download Excel file' : 'Open print-ready report (Print → Save as PDF)';
            return ['link'=>$data['link_path'],'link_label'=>$label];
        }
        if ($name==='booking' && count($data['bookings'])===1) {
            $id=(int)$data['bookings'][0]['id'];
            return ['link'=>($this->user->type==='conductor'?'/admin/receipt/ticket/':'/admin/bookings/ticket/').$id,'link_label'=>'Open verified ticket'];
        }
        return null;
    }

    private function summary(string $name,array $data): string
    {
        $money=static fn($amount)=>'KES '.number_format((float)$amount,2);
        return match($name) {
            'sales'=>$data['scope'].' recorded sales: '.$money($data['totals']['sales']).'. Paid current ticket count: '.$data['paid_ticket_count'].'. Period '.$data['from'].' to '.$data['to'].'.',
            'finance'=>'Gross revenue: '.$money($data['totals']['gross']).'. Net revenue: '.$money($data['totals']['net']).'. Period '.$data['from'].' to '.$data['to'].'.'.(!empty($data['offices'])?' Highest reporting group: '.$data['offices'][0]['office'].' ('.$money($data['offices'][0]['gross_kes']).').':''),
            'trips'=>'Found '.count($data['rows']).' trips, with '.$data['passengers_in_list'].' active passenger records, '.$data['scheduled_in_list'].' scheduled trips and '.$data['available_seats_in_list'].' unoccupied, unlocked scheduled seats in the displayed trips.'.($data['truncated']?' Results limited to 100 trips.':''),
            'sales_collection'=>'Daily sales collection for '.$data['sale_date'].': '.$data['seller_count'].' frontdesk records. '.$data['collected_count'].' already collected ('.$money($data['collected_kes']).'). '.$data['ready_for_collection_count'].' eligible for collection totaling '.$money($data['ready_for_collection_kes']).'. '.$data['pending_expense_reviews_count'].' need expense review.'.($data['truncated']?' Up to 100 seller rows shown.':''),
            'notifications'=>'You have '.$data['unread'].' unread notifications.',
            'pending_bookings'=>'There are '.$data['totals']['pending_count'].' pending passenger payments in scope, with '.$money($data['totals']['outstanding_kes']).' outstanding. Up to 50 booking references are listed.',
            'booking'=>count($data['bookings'])===1?'Found ticket '.$data['bookings'][0]['receipt_number'].'; seat '.$data['bookings'][0]['seat_number'].'.':(count($data['bookings'])?'Matching records are shown below.':'No matching booking is available to your account.'),
            'manifest'=>'Trip manifest: '.count($data['passengers']).' displayed passenger records and '.count($data['parcels']).' displayed parcels. See the scoped lists below.',
            'parcels'=>isset($data['status_counts'])?'Parcel status counts: '.implode(', ',array_map(static fn($row)=>$row['status'].' '.$row['count'],$data['status_counts'])).'.':(!empty($data['parcels'])?'Parcel '.$data['parcels'][0]['parcel_code'].' is '.$data['parcels'][0]['status'].'.':'No matching parcel is available.'),
            'pending_approvals'=>array_sum(array_column($data['pending'],'booking_groups')).' manual online booking groups awaiting review, expected amount '.$money(array_sum(array_column($data['pending'],'expected_kes'))).'. '.array_sum(array_column($data['other_pending'] ?? [],'booking_groups')).' additional online groups with pending non-manual payments. Verify the actual payment status before approval.',
            'pending_expenses'=>array_sum(array_column($data['totals'],'pending_count')).' pending expenses, totaling '.$money(array_sum(array_column($data['totals'],'amount_kes'))).'.',
            'route_performance'=>!empty($data['routes'])?'Top recorded route: '.$data['routes'][0]['origin'].' to '.$data['routes'][0]['destination'].' with '.$money($data['routes'][0]['revenue_kes']).' revenue.':'No paid route sales were found in this period.',
            'staff_sales'=>!empty($data['staff'])?'Highest displayed staff sales: seller #'.$data['staff'][0]['seller_id'].' with '.$money($data['staff'][0]['total_sales_kes']).'.':'No staff sales were found in this period.',
            'export_report'=>'Prepared the '.\App\Services\TransactionRegister::DATASETS[$data['dataset']].' report ('.$data['from'].' to '.$data['to'].') as '.($data['format']==='excel'?'an Excel file':'a print-ready PDF page').($this->user->type==='frontdesk' ? ' — scoped to your own office and sales only.' : '.'),
            default=>'Here are the live records available to your account.',
        };
    }

    private function dateRange(string $message): array
    {
        $today = new DateTimeImmutable('today');
        preg_match_all('/\b\d{4}-\d{2}-\d{2}\b/',$message,$dates);
        if ($dates[0]) return ['from'=>$dates[0][0],'to'=>$dates[0][1] ?? $dates[0][0]];
        $from = $to = $today;
        if (str_contains($message,'yesterday')) $from = $to = $today->modify('-1 day');
        elseif (str_contains($message,'tomorrow')) $from = $to = $today->modify('+1 day');
        elseif (str_contains($message,'this week')) $from = $today->modify('monday this week');
        elseif (str_contains($message,'this month')) $from = $today->modify('first day of this month');
        return ['from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d')];
    }

    // A deterministic, clearly identified operational mode is available during
    // provider setup. It retrieves real data and uses the same authorized tools.
    private function local(string $message,array $history): array
    {
        $lower = mb_strtolower($message);
        $query = $lower;
        if (preg_match('/^(what about|and|how about)\b/',$lower)) {
            foreach (array_reverse($history) as $item) {
                if ($item['role']==='user' && !preg_match('/^(what about|and|how about)\b/i',$item['content'])) {
                    $query = mb_strtolower($item['content']).' '.$lower;
                    break;
                }
            }
        }
        if (preg_match('/\b(compare|difference|change)\b/',$lower)) {
            $reports = [];
            foreach (array_reverse($history) as $item) {
                foreach ($item['sources'] ?? [] as $source) {
                    if (in_array($source['tool'],['sales','finance'],true)) $reports[]=$source;
                }
                if (count($reports)>=2) break;
            }
            if (count($reports)>=2 && $reports[0]['tool']===$reports[1]['tool']) {
                $metric=$reports[0]['tool']==='sales'?'sales':'gross';
                $old=$reports[1]['data']; $new=$reports[0]['data'];
                $a=(float)$old['totals'][$metric]; $b=(float)$new['totals'][$metric];
                $change=$b-$a;
                return ['answer'=>'KES '.number_format($a,2).' ('.$old['from'].' to '.$old['to'].') compared with KES '.number_format($b,2).' ('.$new['from'].' to '.$new['to'].'). Difference: KES '.number_format($change,2).($a!=0?' ('.number_format($change/$a*100,1).'%).':'. Percentage change is unavailable when the starting amount is zero.'),'sources'=>array_slice($reports,0,2)];
            }
        }
        $dates = $this->dateRange($lower);
        if (Guidance::isInstructional($lower)) {
            return ['answer'=>'I need a little more detail to identify the correct screen. Which operation are you trying to complete?'];
        }
        $name = null;
        $args = [];
        if (preg_match('/\bregister (?:a )?parcel (?:on )?trip\s+(\d+)$/i',$message,$match)) {
            $name='register_parcel'; $args=['trip_id'=>(int)$match[1]];
        } elseif (preg_match('/\b(?:create|book) (?:a )?(?:booking|passenger|ticket)\s+(?:on )?trip\s+(\d+)\s+seat\s+(\d+)$/i',$message,$match)) {
            $name='create_booking'; $args=['trip_id'=>(int)$match[1],'seat'=>(int)$match[2]];
        } elseif (preg_match('/\b(?:record|submit|add) expense\s*:\s*([^;]+);\s*([^;]+);\s*(\d+(?:\.\d{1,2})?)$/i',$message,$match)) {
            $name='record_expense'; $args=['category'=>trim($match[1]),'description'=>trim($match[2]),'amount'=>$match[3]];
        } elseif (preg_match('/\bsend (?:a )?notification to (all staff|my office)\s*:\s*(.+)$/is',$message,$match)) {
            $name='send_notification'; $args=['audience'=>strtolower($match[1])==='all staff'?'all_staff':'own_office','message'=>trim($match[2])];
        } elseif (preg_match('/\b(approve|reject) (?:online )?payment\s+([A-Z0-9-]{3,40})$/i',$message,$match)) {
            $name='review_payment'; $args=['reference'=>$match[2],'decision'=>strtolower($match[1])==='approve'?'approved':'rejected'];
        } elseif (preg_match('/\b(approve|reject) expense\s+(\d+)(?:\s*;\s*(.*))?$/i',$message,$match)) {
            $name='review_expense'; $args=['expense_id'=>(int)$match[2],'decision'=>strtolower($match[1])==='approve'?'approved':'rejected','note'=>$match[3] ?? ''];
        } elseif (preg_match('/\bcollect sales\s+(\d+)\s+(\d{4}-\d{2}-\d{2})(?:\s+(\d+(?:\.\d{1,2})?))?$/i',$message,$match)) {
            $name='collect_sales'; $args=['seller_id'=>(int)$match[1],'from'=>$match[2]];
            if (isset($match[3])) $args['amount']=$match[3];
        } elseif (preg_match('/\btransfer\s+(?:ticket\s+)?([A-Z0-9-]{3,40})\s+to\s+seat\s+(\d+)\b/i',$message,$match)) {
            $name='transfer_seat'; $args=['reference'=>$match[1],'seat'=>(int)$match[2]];
        } elseif (preg_match('/\b(?:track|parcel)\s+(?:parcel\s+)?([A-Z0-9-]*\d[A-Z0-9-]*)\b/i',$message,$match)) {
            $name='parcels'; $args=['reference'=>$match[1]];
        } elseif (preg_match('/\b(?:booking|ticket|pnr|receipt)\s+([A-Z0-9-]*\d[A-Z0-9-]*)\b/i',$message,$match)) {
            $name='booking'; $args=['reference'=>$match[1]];
        } elseif (preg_match('/\bmanifest\s+(?:trip\s+)?(\d+)\b/i',$message,$match)) {
            $name='manifest'; $args=['trip_id'=>(int)$match[1]];
        } elseif ($this->isCollectionQuery($query) || preg_match('/\b(money.*collect\w*|collect\w*.*money|mauzo.*siku)\b/',$query)) {
            $name='sales_collection'; $args=['from'=>$dates['from']];
            if (preg_match('/\bseller\s*#?(\d+)\b/',$query,$match)) $args['seller_id']=(int)$match[1];
        } elseif (preg_match('/pending.*approval|online approval/',$query)) $name='pending_approvals';
        elseif (preg_match('/pending.*payment|outstanding fare|unpaid booking/',$query)) {
            $name='pending_bookings';
            if (preg_match('/today|yesterday|tomorrow|this week|this month|\d{4}-\d{2}-\d{2}/',$lower)) $args=$dates;
        }
        elseif (preg_match('/pending.*expense|expense.*approval/',$query)) { $name='pending_expenses'; $args=$dates; }
        elseif (preg_match('/route.*(revenue|performance)|highest.*route/',$query)) { $name='route_performance'; $args=$dates; }
        elseif (preg_match('/revenue|finance|office.*performance|office.*highest/',$query) && $this->user->canReport()) { $name='finance'; $args=$dates; }
        elseif (preg_match('/staff.*sales|teller.*sales/',$query) && $this->user->canReport()) { $name='staff_sales'; $args=$dates; }
        elseif (preg_match('/sales|sold|revenue|performance|banking/',$query)) { $name='sales'; $args=$dates; }
        elseif (preg_match('/parcel|in transit/',$query)) $name='parcels';
        elseif (preg_match('/trip|seat|passenger|occupancy|depart/',$query)) {
            $name='trips'; $args=$dates;
            if (preg_match('/\btrip\s+(\d+)\b/',$lower,$match)) $args=['trip_id'=>(int)$match[1]];
        }
        elseif (preg_match('/recent activity|activity logs/',$query) && $this->user->superadmin) { $name='recent_activity'; $args=$dates; }
        elseif (preg_match('/staff|account.*count/',$query) && $this->user->superadmin) $name='staff_overview';
        elseif (preg_match('/notification/',$query)) $name='notifications';
        elseif (preg_match('/attention|recommend|problem/',$query)) {
            $sources=[];
            $observations=[];
            foreach (['pending_approvals','pending_expenses','trips','parcels'] as $tool) if (isset($this->tools->definitions()[$tool])) {
                $data=$this->tools->run($tool,in_array($tool,['pending_expenses','trips'],true)?$dates:[]);
                $sources[]=['tool'=>$tool,'data'=>$data];
                if ($tool==='pending_approvals') {
                    $count=array_sum(array_column($data['pending'],'booking_groups'));
                    $observations[]=$count.' pending online booking groups. Verify payment references at the office.';
                } elseif ($tool==='pending_expenses') {
                    $count=array_sum(array_column($data['totals'],'pending_count'));
                    $amount=array_sum(array_column($data['totals'],'amount_kes'));
                    $observations[]=$count.' pending expenses totaling KES '.number_format($amount,2).'. Review before daily collection.';
                } elseif ($tool==='trips') {
                    $low=count(array_filter($data['rows'],static fn($row)=>$row['status']==='scheduled' && $row['occupancy_percent']<30));
                    $incomplete=count(array_filter($data['rows'],static fn($row)=>in_array($row['status'],['departed','arrived'],true) && $row['passengers']>$row['boarded']));
                    $observations[]=$low.' scheduled trips below 30% occupied (review indicator); '.$incomplete.' departed or arrived trips with passenger check-in gaps in the displayed range.';
                } else {
                    $count=array_sum(array_column($data['status_counts'],'in_transit_over_two_days'));
                    $observations[]=$count.' parcels in transit over two days. Review their logistics status; two days is a review threshold.';
                }
            }
            return ['answer'=>"Operational observations from your authorized records:\n- ".implode("\n- ",$observations),'sources'=>$sources];
        }
        if ($name) {
            $data = $this->tools->run($name,$args);
            if (!empty($data['confirmation_required'])) return ['answer'=>'Please review the proposed action before confirming.','pending'=>$data];
            $answer=$this->summary($name,$data);
            return ['answer'=>$answer,'sources'=>[['tool'=>$name,'data'=>$data]]]+($this->resultLink($name,$data) ?? []);
        }
        return ['answer'=>"I can help with authorized operations using live data and system guidance. Try today’s trips, your available sales report, parcel tracking with a code, or a how-to question. Conversational AI is awaiting provider configuration."];
    }
}

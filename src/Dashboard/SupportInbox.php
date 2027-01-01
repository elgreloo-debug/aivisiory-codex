<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;

use AIVisiory\Ui\Grid;
use PDO;
require_once __DIR__.'/../Ui/Grid.php';

/** Private support tickets and their messages have independent search terms and cursors. */
final class SupportInbox
{
    private static function e(string $v):string {
        return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    private static function grid(array $query,string $lang,string $name,array $labels):Grid {
        $grid=Grid::live($query,$lang,20,$labels,$name);
        if($grid->blocks!==1)throw new \InvalidArgumentException('INVALID_PAGE');
        return $grid;
    }

    /** Carry only the other list's whitelisted state, never arbitrary query tokens. */
    private static function params(Grid $grid,string $name):array {
        return [$name.'_sort'=>$grid->sort,$name.'_dir'=>strtolower($grid->direction),
            $name.'_page'=>$grid->page]+($grid->search!==''?[$name.'_q'=>$grid->search]:[]);
    }

    /** Trusted SQL fragments are supplied only by the two fixed call sites below. */
    private static function rows(PDO $db,Grid &$grid,string $name,string $select,string $from,array $params,
                                 array $columns,string $id,array $search=[]):array {
        $where=$from.$grid->filter($search?:array_values($columns),$params);
        $q=$db->prepare('SELECT COUNT(*) '.$where);
        $q->execute($params);
        $count=(int)$q->fetchColumn();
        if(!$grid->fragment&&$grid->page>1&&$grid->offset>=$count){
            $grid=self::grid([$name.'_page'=>1]+self::params($grid,$name),$grid->language(),$name,$grid->labels());
        }
        if($grid->offset>=$count)return [$count,[]];
        $order=$grid->sort==='id'?$id.' '.$grid->direction:$grid->order($columns,$id.' '.$grid->direction);
        $q=$db->prepare("SELECT $select $where ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset");
        $q->execute($params);
        return [$count,$q->fetchAll(PDO::FETCH_ASSOC)];
    }

    /** Called after SessionGuard has checked the live membership and credential version. */
    public static function read(PDO $db,array $identity,array $query,string $lang,array $t):array {
        $ticketLabels=['id'=>'№','subject'=>$t['subject'],'status'=>$t['status'],'created'=>$t['created'],'updated'=>$t['updated']];
        $messageLabels=['author'=>$t['author'],'created'=>$t['date'],'message'=>$t['message']];
        $tickets=self::grid($query,$lang,'tickets',['updated'=>$t['updated']]+$ticketLabels);
        $thread=self::grid($query,$lang,'thread',['created'=>$t['date']]+$messageLabels);
        if($tickets->fragment&&$thread->fragment)throw new \InvalidArgumentException('INVALID_FRAGMENT');
        $tenant=$identity['tenant_id'];
        $user=$identity['user_id'];
        $selected=null;
        $base=['lang'=>$lang];
        if(isset($query['ticket_id'])){
            $id=filter_var($query['ticket_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$id)throw new \InvalidArgumentException('INVALID_TICKET');
            $q=$db->prepare('SELECT id,subject,status FROM support_tickets WHERE id=? AND tenant_id=? AND user_id=?');
            $q->execute([$id,$tenant,$user]);
            $selected=$q->fetch(PDO::FETCH_ASSOC);
            if(!$selected)throw new \RuntimeException('TICKET_NOT_FOUND');
            $base['ticket_id']=$id;
        }elseif($thread->fragment)throw new \InvalidArgumentException('INVALID_TICKET');

        $ticketTable=$threadTable='';
        if(!$thread->fragment){
            $states=Grid::eventLabels($db,'t.status',$t['states']);
            $columns=['id'=>'t.id','subject'=>'t.subject','status'=>$states,'created'=>'t.created_at','updated'=>'t.updated_at'];
            [$count,$rows]=self::rows($db,$tickets,'tickets','t.id,t.subject,t.status,t.created_at,t.updated_at',
                'FROM support_tickets t WHERE t.tenant_id=? AND t.user_id=?',[$tenant,$user],$columns,'t.id',
                ["CONCAT('#',t.id)",'t.subject',$states,'t.created_at','t.updated_at']);
            $html='';
            $position=self::params($tickets,'tickets');
            foreach($rows as $row){
                $id=(int)$row['id'];
                // Opening another ticket starts its own thread at the most recent message.
                $href='?'.self::e(http_build_query(['lang'=>$lang,'ticket_id'=>$id]+$position,'','&')).'#support-thread';
                $active=$id===($base['ticket_id']??null)?' aria-current="page"':'';
                $html.='<tr data-row-id="'.$id.'"><td>#'.$id.'</td><td><a href="'.$href.'"'.$active.'>'
                    .self::e($row['subject']).'</a></td><td>'.self::e($t['states'][$row['status']]).'</td><td>'
                    .self::e($row['created_at']).'</td><td>'.self::e($row['updated_at']).'</td></tr>';
            }
            $ticketTable=$tickets->liveTable($base+($selected?self::params($thread,'thread'):[]),
                $count,$t['list'],$ticketLabels,$html,$t['empty'],$t['find_ticket']);
        }
        if($selected&&!$tickets->fragment){
            $author=Grid::eventLabels($db,'m.author_type',$t['authors']);
            $columns=['author'=>$author,'created'=>'m.created_at','message'=>'m.body'];
            [$count,$rows]=self::rows($db,$thread,'thread','m.id,m.author_type,m.created_at,m.body',
                'FROM support_ticket_messages m WHERE m.ticket_id=? AND m.tenant_id=? AND m.customer_user_id=?',
                [$base['ticket_id'],$tenant,$user],$columns,'m.id');
            $html='';
            foreach($rows as $row){
                $html.='<tr data-row-id="'.(int)$row['id'].'"><td><strong>'.self::e($t['authors'][$row['author_type']])
                    .'</strong></td><td>'.self::e($row['created_at']).'</td><td>'.nl2br(self::e($row['body'])).'</td></tr>';
            }
            $threadTable=$thread->liveTable($base+self::params($tickets,'tickets'),
                $count,$t['thread'],$messageLabels,$html,$t['no_messages'],$t['find_message']);
        }
        $fragment=$thread->fragment?$threadTable:($tickets->fragment?$ticketTable:null);
        return compact('selected','ticketTable','threadTable','fragment');
    }
}

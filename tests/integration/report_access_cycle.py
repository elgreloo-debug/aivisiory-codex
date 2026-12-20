"""Use disposable MySQL and PHP sessions to exercise the actual report endpoint."""
import json
import tempfile
from pathlib import Path
from disposable_pitr import DB, server, check, sql, php


def run(root):
    with server(root/'reports',106) as sock:
        sql(sock,'CREATE DATABASE '+DB+' CHARACTER SET utf8mb4')
        php(sock,'scripts/migrate.php','--apply')
        a,b=json.loads(php(sock,'-d','display_errors=stderr','-r',r"""
            require_once 'tests/support/LargeDatasetFixture.php';
            require_once 'src/ServiceWorkbench/Store.php';
            $data=json_decode(file_get_contents('tests/fixtures/service_inputs_v276.json'),true)['inputs']['keyword_research'];
            foreach (range(1,2) as $i) {
                $f=new LargeDatasetFixture();
                $run=AIVisiory\ServiceWorkbench\Store::save($f->db,$f->tenant,$f->user,$f->projects[0],
                    'keyword_research',$data,bin2hex(random_bytes(16)),'en');
                $rows[]=[$f->tenant,$f->user,$f->projects[0],$run['report_id'],$f->other,$f->projects[1]];
            }
            echo json_encode($rows);
        """))
        def request(row,fmt,expected):
            response=php(sock,'-d','session.save_path='+str(root),'-r',r"""
                require_once 'src/Db.php';
                $db=AIVisiory\Infrastructure\Db::connect();
                $q=$db->prepare('SELECT credentials_version FROM users WHERE id=?');
                $q->execute([$argv[2]]);
                session_start();
                $_SESSION=['authenticated_at'=>time(),'last_seen_at'=>time(),'tenant_id'=>(int)$argv[1],
                    'user_id'=>(int)$argv[2],'credentials_version'=>(int)$q->fetchColumn()];
                $_COOKIE[session_name()]=session_id();
                session_write_close();
                $_SERVER['REQUEST_METHOD']='GET';
                $_GET=['project_id'=>$argv[3],'report_id'=>$argv[4],'format'=>$argv[5],'report_kind'=>'service'];
                register_shutdown_function(static function(){echo ' HTTP:'.(http_response_code()?:200);});
                require_once 'public/api/local_reports.php';
            """,*map(str,row[:4]),fmt)
            body,status=response.rsplit(' HTTP:',1)
            check(int(status) in expected,f'{fmt}: expected {expected}, got {status}')
            if status!='200':
                check('keyword_research' not in body and 'error' in json.loads(body),'data exposed')
            elif fmt=='json':
                check('keyword_research' in body and isinstance(json.loads(body),dict),'report missing')
            else:
                check(len(body)>100 and '\n' in body and not body.startswith('{'),'empty export')
            return body

        def change(action):
            php(sock,'-d','display_errors=stderr','-r',r"""
                require_once 'src/Db.php';
                require_once 'src/Dashboard/ProjectLifecycle.php';
                require_once 'src/DataLifecycle/ProjectErasure.php';
                use AIVisiory\DataLifecycle\ProjectErasure;
                $db=AIVisiory\Infrastructure\Db::connect();
                $args=[$db,(int)$argv[1],(int)$argv[2],(int)$argv[3]];
                if ($argv[4]==='purge') {
                    $preview=ProjectErasure::preview(...$args);
                    ProjectErasure::purge(...array_merge($args,['large.example',$preview['sha256'],bin2hex(random_bytes(16))]));
                } elseif ($argv[4]==='archive') AIVisiory\Dashboard\ProjectLifecycle::archive(...$args);
                else AIVisiory\Dashboard\ProjectLifecycle::restore(...$args);
            """,*map(str,a[:3]),action)

        original={}
        for fmt in ['json','csv']:
            for x,y in [(a,b),(b,a)]:
                original[x[0],fmt]=request(x,fmt,[200])
                request([*x[:3],y[3]],fmt,[404])
                request([*x[:2],*y[2:4]],fmt,[403,404])
                request([x[0],x[4],*x[2:4]],fmt,[404])
                request([*x[:2],x[5],x[3]],fmt,[404])
        for action in ['archive','restore','archive','purge']:
            change(action)
            for fmt in ['json','csv']:
                if action=='restore':
                    check(request(a,fmt,[200])==original[a[0],fmt],'restored output changed')
                else:
                    request(a,fmt,[403,404])
                check(request(b,fmt,[200])==original[b[0],fmt],'other customer changed')
        check(sql(sock,f'SELECT COUNT(*) FROM {DB}.service_runs WHERE id={a[3]}')=='0','report survived purge')
        print('PASS two customers, shared project and cross-project denials, JSON/CSV archive, restore and purge')


if __name__=='__main__':
    with tempfile.TemporaryDirectory(prefix='cycle-',dir='/tmp') as directory:
        run(Path(directory))

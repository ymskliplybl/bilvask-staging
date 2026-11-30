<?php
namespace Bilvask\Subscriptions;

final class Store {
    private $db;
    public string $table;
    public function __construct() { global $wpdb; $this->db=$wpdb; $this->table=$wpdb->prefix.'bilvask_sub_records'; }
    public function install(): void {
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $charset=$this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->table} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            kind varchar(24) NOT NULL,
            reference varchar(100) NOT NULL,
            owner bigint unsigned NOT NULL DEFAULT 0,
            state varchar(32) NOT NULL,
            payload longtext NOT NULL,
            updated bigint NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY identity (kind,reference),
            KEY owner_kind (owner,kind),
            KEY state_kind (kind,state)
        ) ENGINE=InnoDB $charset;");
    }
    private function decode($row): ?array {
        if (!$row) return null;
        $payload=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
        return ['id'=>(int)$row['id'],'kind'=>$row['kind'],'ref'=>$row['reference'],'owner'=>(int)$row['owner'],'state'=>$row['state'],'data'=>$payload];
    }
    public function get(int $id): ?array {
        return $this->decode($this->db->get_row($this->db->prepare("SELECT * FROM {$this->table} WHERE id=%d",$id),ARRAY_A));
    }
    public function find(string $kind,string $ref): ?array {
        return $this->decode($this->db->get_row($this->db->prepare("SELECT * FROM {$this->table} WHERE kind=%s AND reference=%s",$kind,$ref),ARRAY_A));
    }
    public function list(string $kind,int $owner=0,int $limit=1000): array {
        $where=$owner ? $this->db->prepare(' AND owner=%d',$owner) : '';
        $rows=$this->db->get_results($this->db->prepare("SELECT * FROM {$this->table} WHERE kind=%s $where ORDER BY id DESC LIMIT %d",$kind,$limit),ARRAY_A);
        return array_map(fn($r)=>$this->decode($r),$rows?:[]);
    }
    public function page(string $kind,int $after,int $limit=50): array {
        $rows=$this->db->get_results($this->db->prepare("SELECT * FROM {$this->table} WHERE kind=%s AND id>%d ORDER BY id ASC LIMIT %d",$kind,$after,$limit),ARRAY_A);
        return array_map(fn($r)=>$this->decode($r),$rows?:[]);
    }
    public function create(string $kind,string $ref,string $state,array $data,int $owner=0): array {
        $ok=$this->db->insert($this->table,['kind'=>$kind,'reference'=>$ref,'owner'=>$owner,'state'=>$state,'payload'=>wp_json_encode($data),'updated'=>time()]);
        if (!$ok) throw new \RuntimeException('Record could not be saved.');
        return $this->get((int)$this->db->insert_id);
    }
    public function save(array $record): array {
        $ok=$this->db->update($this->table,['state'=>$record['state'],'payload'=>wp_json_encode($record['data']),'updated'=>time()],['id'=>$record['id']]);
        if ($ok===false) throw new \RuntimeException('Record could not be updated.');
        return $record;
    }
    /** Connection-scoped advisory lock: no timeout lease can expire mid-charge. */
    public function locked(string $key, callable $fn) {
        $name='bvsub:'.substr(hash('sha256',$this->table.':'.$key),0,48);
        if ((int)$this->db->get_var($this->db->prepare('SELECT GET_LOCK(%s, 0)',$name))!==1) throw new \RuntimeException('Busy; please retry shortly.');
        try { return $fn(); } finally { $this->db->get_var($this->db->prepare('SELECT RELEASE_LOCK(%s)',$name)); }
    }
    public function audit(string $event,int $owner,array $details=[]): void {
        $this->create('event',wp_generate_uuid4(),'recorded',['event'=>$event,'at'=>time(),'staff'=>get_current_user_id(),'details'=>$details],$owner);
    }
}

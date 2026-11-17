<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

/** Local single-process-host demo persistence. NOT a production database. */
final class DemoPersistentInbox
{
    public function __construct(private readonly string $file)
    {
        if ($file === '' || !is_dir(dirname($file))) throw new InvalidArgumentException('No demo storage directory');
    }
    private function transaction(callable $callback): mixed
    {
        $handle = @fopen($this->file, 'c+b');
        if ($handle === false) throw new RuntimeException('Cannot open store');
        try {
            if (!flock($handle, LOCK_EX)) throw new RuntimeException('Cannot lock store');
            rewind($handle);
            $raw = stream_get_contents($handle);
            if ($raw === false) throw new RuntimeException('Cannot read store');
            $db = $raw === '' ? ['schema'=>1, 'conversations'=>[]] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($db) || ($db['schema'] ?? null) !== 1 || !is_array($db['conversations'] ?? null)) {
                throw new DomainException('Invalid demo store');
            }
            [$answer,$changed] = $callback($db);
            if ($changed) {
                $json = json_encode($db, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                rewind($handle);
                if (fwrite($handle, $json) !== strlen($json) || !ftruncate($handle, strlen($json)) || !fflush($handle)) {
                    throw new RuntimeException('Cannot write store');
                }
            }
            flock($handle, LOCK_UN);
            return $answer;
        } finally { fclose($handle); }
    }
    private static function requireId(string $id): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $id)) throw new InvalidArgumentException('Invalid ID');
    }
    public function create(string $tenant, string $id, string $customer): void
    {
        self::requireId($tenant); self::requireId($id); self::requireId($customer);
        $this->transaction(static function (array &$db) use ($tenant,$id,$customer): array {
            if (isset($db['conversations'][$id])) throw new DomainException('Duplicate conversation');
            $db['conversations'][$id] = [
                'id'=>$id,'tenant_id'=>$tenant,'customer_id'=>$customer,
                'status'=>'NEW','version'=>0,'messages'=>[]
            ];
            return [null,true];
        });
    }
    public function get(string $tenant, string $id): array
    {
        self::requireId($tenant); self::requireId($id);
        return $this->transaction(static function (array &$db) use ($tenant,$id): array {
            $item = $db['conversations'][$id] ?? null;
            if (!is_array($item) || ($item['tenant_id'] ?? null) !== $tenant) {
                throw new DomainException('Conversation unavailable');
            }
            return [$item,false];
        });
    }
    public function listForTenant(string $tenant): array
    {
        self::requireId($tenant);
        return $this->transaction(static function (array &$db) use ($tenant): array {
            $out=[];
            foreach ($db['conversations'] as $item) {
                if (($item['tenant_id'] ?? null) === $tenant) {
                    $out[]=['id'=>$item['id'],'customer_id'=>$item['customer_id'],
                        'status'=>$item['status'],'version'=>$item['version']];
                }
            }
            return [$out,false];
        });
    }
    public function transition(string $tenant, string $id, int $expectedVersion, string $target): array
    {
        self::requireId($tenant); self::requireId($id);
        return $this->transaction(static function (array &$db) use ($tenant,$id,$expectedVersion,$target): array {
            $item = $db['conversations'][$id] ?? null;
            if (!is_array($item) || ($item['tenant_id'] ?? null) !== $tenant) throw new DomainException('Conversation unavailable');
            if ($item['version'] !== $expectedVersion) throw new DomainException('Version conflict');
            $item['status'] = \LaylatyAI\Security\ConversationStateMachine::transition($item['status'],$target);
            $item['version']++;
            $db['conversations'][$id]=$item;
            return [$item,true];
        });
    }
    /** Caller must authenticate tenant and verify response source BEFORE invoking. */
    public function appendAgentReply(string $tenant, string $id, int $expectedVersion, string $verifiedText): array
    {
        self::requireId($tenant); self::requireId($id);
        if (trim($verifiedText)==='' || strlen($verifiedText)>4000) throw new DomainException('Invalid reply');
        return $this->transaction(static function (array &$db) use ($tenant,$id,$expectedVersion,$verifiedText): array {
            $item=$db['conversations'][$id] ?? null;
            if (!is_array($item) || ($item['tenant_id'] ?? null) !== $tenant) throw new DomainException('Conversation unavailable');
            if ($item['version'] !== $expectedVersion) throw new DomainException('Version conflict');
            \LaylatyAI\Security\ConversationStateMachine::requireAgentReply($item['status']);
            $item['messages'][]=['speaker'=>'ai','text'=>$verifiedText,'source'=>'SIMULATED_VERIFIED'];
            $item['version']++;
            $db['conversations'][$id]=$item;
            return [$item,true];
        });
    }
}

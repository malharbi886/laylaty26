<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

use DomainException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Durable *local demo only* for merchant applications.
 * No real authentication, database, attachments or production server integration.
 * Caller IDs represent pre-authenticated identities ONLY in unit tests.
 */
final class DemoPersistentMerchantApplications
{
    public function __construct(
        private readonly string $file,
        private readonly array $adminIds
    ) {
        if ($file === '' || !is_dir(dirname($file)) || !$adminIds) {
            throw new InvalidArgumentException('Invalid demo storage configuration');
        }
        foreach ($adminIds as $id) self::id($id);
        if (count($adminIds) !== count(array_unique($adminIds))) {
            throw new InvalidArgumentException('Duplicate administrator');
        }
    }

    /** Local single-file transaction. Not a substitute for an ACID database. */
    private function transaction(callable $callback): mixed
    {
        $handle = @fopen($this->file, 'c+b');
        if ($handle === false) throw new RuntimeException('Cannot open demo store');
        try {
            if (!flock($handle, LOCK_EX)) throw new RuntimeException('Cannot lock demo store');
            rewind($handle);
            $raw = stream_get_contents($handle);
            if (!is_string($raw)) throw new RuntimeException('Cannot read demo store');
            $data = $raw === ''
                ? ['schema'=>1,'applications'=>[]]
                : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data) || ($data['schema'] ?? null) !== 1
                || !is_array($data['applications'] ?? null)) {
                throw new DomainException('Invalid demo storage schema');
            }
            [$result,$changed] = $callback($data);
            if ($changed) {
                $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                rewind($handle);
                if (fwrite($handle, $encoded) !== strlen($encoded)
                    || !ftruncate($handle, strlen($encoded)) || !fflush($handle)) {
                    throw new RuntimeException('Cannot persist demo application');
                }
            }
            flock($handle, LOCK_UN);
            return $result;
        } finally { fclose($handle); }
    }

    private static function id(string $value): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $value)) {
            throw new InvalidArgumentException('Invalid identifier');
        }
    }

    private static function validateChoices(array $codes): void
    {
        if ($codes === [] || !array_is_list($codes)) throw new InvalidArgumentException('Choose a service');
        foreach ($codes as $code) {
            if (!is_string($code) || !array_key_exists($code, DemoLaylatyMerchantOnboarding::SERVICES)) {
                throw new InvalidArgumentException('Unknown service');
            }
        }
        if (count($codes) !== count(array_unique($codes))) throw new InvalidArgumentException('Duplicate service');
    }

    private function admin(string $adminId): void
    {
        if (!in_array($adminId, $this->adminIds, true)) {
            throw new DomainException('Administrator required');
        }
    }

    private static function owned(array $applications, string $id, string $merchantId): array
    {
        $a = $applications[$id] ?? null;
        if (!is_array($a) || ($a['merchant_id'] ?? null) !== $merchantId) {
            throw new DomainException('Application unavailable');
        }
        return $a;
    }

    /** Choice selection and submission happen together, before admin review. */
    public function submit(string $id, string $merchantId, string $businessName, array $codes): array
    {
        self::id($id);
        self::id($merchantId);
        self::validateChoices($codes);
        if (trim($businessName)==='' || strlen($businessName)>200) {
            throw new InvalidArgumentException('Invalid business name');
        }
        return $this->transaction(static function (array &$db) use ($id,$merchantId,$businessName,$codes): array {
            if (isset($db['applications'][$id])) throw new DomainException('Duplicate application');
            foreach ($db['applications'] as $existing) {
                if ($existing['merchant_id'] === $merchantId
                    && in_array($existing['status'], ['PENDING','APPROVED'], true)) {
                    throw new DomainException('Active merchant application already exists');
                }
            }
            $entry = [
                'id'=>$id,'merchant_id'=>$merchantId,'business_name'=>$businessName,
                'status'=>'PENDING','services'=>array_fill_keys($codes,'SELECTED'),
                'reviewed_by'=>null,'version'=>0,
                'audit'=>[['action'=>'SUBMITTED','actor'=>$merchantId,'version'=>0]]
            ];
            $db['applications'][$id] = $entry;
            return [self::merchantView($entry), true];
        });
    }

    public function read(string $id, string $merchantId): array
    {
        self::id($id);self::id($merchantId);
        return $this->transaction(static function (array &$db) use ($id,$merchantId): array {
            return [self::merchantView(self::owned($db['applications'],$id,$merchantId)), false];
        });
    }

    /** Merchant sees only their own synthetic applications. */
    public function listForMerchant(string $merchantId): array
    {
        self::id($merchantId);
        return $this->transaction(static function (array &$db) use ($merchantId): array {
            $out=[];
            foreach ($db['applications'] as $entry) {
                if ($entry['merchant_id'] === $merchantId) $out[]=self::merchantView($entry);
            }
            return [$out,false];
        });
    }

    public function listForAdmin(string $adminId, ?string $status = null): array
    {
        $this->admin($adminId);
        if ($status !== null && !in_array($status,['PENDING','APPROVED','REJECTED'],true)) {
            throw new InvalidArgumentException('Invalid status filter');
        }
        return $this->transaction(static function (array &$db) use ($status): array {
            $result=[];
            foreach ($db['applications'] as $entry) {
                if ($status === null || $entry['status'] === $status) $result[] = $entry;
            }
            return [$result, false];
        });
    }

    /** Version is mandatory to prevent stale admin approvals after concurrent review. */
    public function review(string $id,string $adminId,bool $approve,int $expectedVersion): array
    {
        $this->admin($adminId);self::id($id);
        return $this->transaction(static function (array &$db) use ($id,$adminId,$approve,$expectedVersion): array {
            $entry=$db['applications'][$id] ?? null;
            if (!is_array($entry)) throw new DomainException('Application unavailable');
            if ($entry['version'] !== $expectedVersion) throw new DomainException('Version conflict');
            if ($entry['status'] !== 'PENDING') throw new DomainException('Already reviewed');
            $entry['status']=$approve?'APPROVED':'REJECTED';
            $entry['reviewed_by']=$adminId;
            $entry['version']++;
            $entry['audit'][]=['action'=>$approve?'APPROVED':'REJECTED','actor'=>$adminId,'version'=>$entry['version']];
            $db['applications'][$id]=$entry;
            return [$entry,true];
        });
    }

    /** Approval is NOT activation; only individually selected services can be enabled. */
    public function activate(string $id,string $adminId,string $service,int $expectedVersion): array
    {
        $this->admin($adminId);self::id($id);
        if (!array_key_exists($service,DemoLaylatyMerchantOnboarding::SERVICES)) {
            throw new InvalidArgumentException('Unknown service');
        }
        return $this->transaction(static function (array &$db) use ($id,$adminId,$service,$expectedVersion): array {
            $entry=$db['applications'][$id] ?? null;
            if (!is_array($entry)) throw new DomainException('Application unavailable');
            if ($entry['version'] !== $expectedVersion) throw new DomainException('Version conflict');
            if ($entry['status']!=='APPROVED' || ($entry['services'][$service] ?? null)!=='SELECTED') {
                throw new DomainException('Service cannot activate');
            }
            $entry['services'][$service]='ACTIVE';
            $entry['version']++;
            $entry['audit'][]=['action'=>'SERVICE_ACTIVATED','actor'=>$adminId,'service'=>$service,'version'=>$entry['version']];
            $db['applications'][$id]=$entry;
            return [$entry,true];
        });
    }

    private static function merchantView(array $entry): array
    {
        return [
            'id'=>$entry['id'],'business_name'=>$entry['business_name'],
            'status'=>$entry['status'],'services'=>$entry['services'],
            'version'=>$entry['version'],
        ];
    }
}

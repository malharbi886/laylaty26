<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;
use DomainException;
use InvalidArgumentException;

/** Demo account registry. Password hashes only; no persistence or real login sessions. */
final class DemoAccountRegistry
{
    private array $users = [];
    private array $tenants = [];
    private array $memberships = [];

    public function registerUser(string $id, string $email, string $password): void
    {
        $email = strtolower(trim($email));
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $id)
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12
            || strlen($password) > 1024 || isset($this->users[$id])) {
            throw new InvalidArgumentException('Invalid or duplicate account');
        }
        foreach ($this->users as $user) {
            if ($user['email'] === $email) throw new InvalidArgumentException('Duplicate email');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash)) throw new DomainException('Password hash failed');
        $this->users[$id] = ['email'=>$email,'password_hash'=>$hash,'active'=>true];
    }

    public function registerTenant(string $tenantId, string $name, string $ownerId): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $tenantId)
            || trim($name)==='' || strlen($name)>200 || isset($this->tenants[$tenantId])
            || !isset($this->users[$ownerId]) || !$this->users[$ownerId]['active']) {
            throw new InvalidArgumentException('Invalid company registration');
        }
        $this->tenants[$tenantId]=['name'=>$name,'status'=>'ACTIVE'];
        $this->memberships[$tenantId][$ownerId]=['role'=>'OWNER','active'=>true];
    }

    public function addMember(string $tenantId, string $ownerId, string $userId, string $role): void
    {
        $this->requireOwner($tenantId,$ownerId);
        if (!isset($this->users[$userId]) || !$this->users[$userId]['active']
            || !in_array($role,['MANAGER','AGENT','VIEWER'],true)
            || isset($this->memberships[$tenantId][$userId])) {
            throw new DomainException('Membership unavailable');
        }
        $this->memberships[$tenantId][$userId]=['role'=>$role,'active'=>true];
    }

    public function setMemberActive(string $tenantId, string $ownerId, string $userId, bool $active): void
    {
        $this->requireOwner($tenantId,$ownerId);
        $member=$this->memberships[$tenantId][$userId] ?? null;
        if ($member===null || $member['role']==='OWNER') throw new DomainException('Cannot change owner');
        $this->memberships[$tenantId][$userId]['active']=$active;
    }

    public function suspendTenant(string $tenantId, string $ownerId): void
    {
        $this->requireOwner($tenantId,$ownerId);
        $this->tenants[$tenantId]['status']='SUSPENDED';
    }

    public function disableUser(string $userId): void
    {
        if (!isset($this->users[$userId])) throw new DomainException('Unknown user');
        $this->users[$userId]['active']=false;
    }

    public function verifyCredentials(string $email, string $password): string
    {
        $email=strtolower(trim($email));
        foreach ($this->users as $id=>$user) {
            if ($user['email']===$email && $user['active'] && password_verify($password,$user['password_hash'])) {
                return $id;
            }
        }
        throw new DomainException('Invalid credentials');
    }

    public function membership(string $tenantId, string $userId): array
    {
        $member=$this->memberships[$tenantId][$userId] ?? null;
        if (($this->tenants[$tenantId]['status'] ?? null)!=='ACTIVE'
            || !($this->users[$userId]['active'] ?? false) || !($member['active'] ?? false)) {
            throw new DomainException('Membership access denied');
        }
        return ['tenant_id'=>$tenantId,'user_id'=>$userId,'role'=>$member['role']];
    }

    public function directory(): SaasTenantDirectory
    {
        $tenants=[];
        foreach ($this->tenants as $id=>$tenant) {
            $tenants[]=['id'=>$id,'name'=>$tenant['name'],'status'=>$tenant['status']];
        }
        $roles=[
            'OWNER'=>['conversation.read','conversation.write','ai.reply','knowledge.manage'],
            'MANAGER'=>['conversation.read','conversation.write','ai.reply','knowledge.manage'],
            'AGENT'=>['conversation.read','conversation.write'],
            'VIEWER'=>['conversation.read'],
        ];
        $members=[];
        foreach ($this->memberships as $tenant=>$users) {
            foreach ($users as $user=>$member) {
                $members[]=['tenant_id'=>$tenant,'user_id'=>$user,
                    'permissions'=>$roles[$member['role']],
                    'active'=>$member['active'] && ($this->users[$user]['active'] ?? false)];
            }
        }
        return new SaasTenantDirectory($tenants,$members);
    }

    private function requireOwner(string $tenantId,string $userId): void
    {
        if (($this->tenants[$tenantId]['status'] ?? null)!=='ACTIVE'
            || !($this->users[$userId]['active'] ?? false)
            || ($this->memberships[$tenantId][$userId]['role'] ?? null)!=='OWNER'
            || !($this->memberships[$tenantId][$userId]['active'] ?? false)) {
            throw new DomainException('Owner authorization required');
        }
    }
}

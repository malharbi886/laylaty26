<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;
use DomainException;
use InvalidArgumentException;

/**
 * Prototype of Laylaty merchant onboarding/service-selection rules.
 * NOT attached to Laylaty production signup, billing, or admin authentication.
 */
final class DemoLaylatyMerchantOnboarding
{
    public const SERVICES = [
        'LAYLATY_MARKETPLACE' => 'متجر على منصة ليلتي',
        'LAYLATY_POS' => 'نظام كاشير',
        'LAYLATY_ACCOUNTING' => 'برنامج ليلتي المحاسبي',
        'LAYLATY_HALLS' => 'برنامج ليلتي لإدارة القاعات',
        'LAYLATY_AI' => 'موظف ليلتي الذكي',
    ];
    private array $requests = [];

    /** Admin IDs are *trusted, pre-provisioned server identities* in this demo. */
    public function __construct(private readonly array $adminIds)
    {
        if ($adminIds === [] || count($adminIds) !== count(array_unique($adminIds))) {
            throw new InvalidArgumentException('Invalid configured administrators');
        }
        foreach ($adminIds as $id) {
            if (!is_string($id) || trim($id) === '') throw new InvalidArgumentException('Invalid admin ID');
        }
    }

    public function submit(string $requestId, string $merchantId, string $businessName): array
    {
        self::validId($requestId);
        self::validId($merchantId);
        if (trim($businessName) === '' || strlen($businessName) > 200 || isset($this->requests[$requestId])) {
            throw new InvalidArgumentException('Invalid or duplicate application');
        }
        foreach ($this->requests as $existing) {
            if ($existing['merchant_id'] === $merchantId
                && in_array($existing['status'], ['PENDING', 'APPROVED'], true)) {
                throw new DomainException('Merchant already has an active application');
            }
        }
        $this->requests[$requestId] = [
            'id'=>$requestId,'merchant_id'=>$merchantId,'business_name'=>$businessName,
            'status'=>'PENDING','reviewed_by'=>null,'services'=>[]
        ];
        return $this->read($requestId,$merchantId);
    }

    /**
     * Complete registration in one operation: select services BEFORE submitting
     * the application for admin review. Demo in-memory workflow only.
     */
    public function submitWithServices(
        string $requestId,
        string $merchantId,
        string $businessName,
        array $codes
    ): array {
        self::validateServiceCodes($codes);
        $this->submit($requestId, $merchantId, $businessName);
        return $this->chooseServices($requestId, $merchantId, $codes);
    }

    public function review(string $requestId, string $adminId, bool $approved): array
    {
        if (!in_array($adminId, $this->adminIds, true)) throw new DomainException('Administrator required');
        $request =& $this->existing($requestId);
        if ($request['status'] !== 'PENDING') throw new DomainException('Application already reviewed');
        if ($approved && $request['services'] === []) throw new DomainException('Services must be selected at registration');
        $request['status'] = $approved ? 'APPROVED' : 'REJECTED';
        $request['reviewed_by'] = $adminId;
        return $this->adminView($request);
    }

    public function chooseServices(string $requestId, string $merchantId, array $codes): array
    {
        $request =& $this->owned($requestId,$merchantId);
        if ($request['status'] !== 'PENDING') throw new DomainException('Service choices can change only while application is pending');
        self::validateServiceCodes($codes);
        // Selection is NOT activation. Each service requires its own provisioning/terms.
        $request['services'] = array_fill_keys($codes, 'SELECTED');
        return $this->read($requestId,$merchantId);
    }

    /** Read-only admin queue; administrator identity must come from a verified session in production. */
    public function listForAdmin(string $adminId, ?string $status = null): array
    {
        $this->requireAdmin($adminId);
        if ($status !== null && !in_array($status, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
            throw new InvalidArgumentException('Invalid application filter');
        }
        $result = [];
        foreach ($this->requests as $request) {
            if ($status === null || $request['status'] === $status) {
                $result[] = $this->adminView($request);
            }
        }
        return $result;
    }

    public function readForAdmin(string $requestId, string $adminId): array
    {
        $this->requireAdmin($adminId);
        $request =& $this->existing($requestId);
        return $this->adminView($request);
    }

    private function requireAdmin(string $adminId): void
    {
        if (!in_array($adminId, $this->adminIds, true)) {
            throw new DomainException('Administrator required');
        }
    }

    public function serviceStatus(string $requestId, string $merchantId, string $code): string
    {
        $request =& $this->owned($requestId,$merchantId);
        if ($request['status'] !== 'APPROVED') throw new DomainException('Not approved');
        if (!array_key_exists($code,self::SERVICES)) throw new InvalidArgumentException('Unknown service');
        return $request['services'][$code] ?? 'NOT_SELECTED';
    }

    public function activate(string $requestId, string $adminId, string $code): void
    {
        if (!in_array($adminId,$this->adminIds,true)) throw new DomainException('Administrator required');
        $request =& $this->existing($requestId);
        if ($request['status'] !== 'APPROVED' || ($request['services'][$code] ?? null) !== 'SELECTED') {
            throw new DomainException('Service not selected or application not approved');
        }
        // Admin demonstration only. Production requires billing/eligibility and fulfillment checks.
        $request['services'][$code]='ACTIVE';
    }

    public function read(string $requestId,string $merchantId): array
    {
        $request =& $this->owned($requestId,$merchantId);
        return $this->merchantView($request);
    }

    private function &existing(string $requestId): array
    {
        if (!isset($this->requests[$requestId])) throw new DomainException('Application not found');
        return $this->requests[$requestId];
    }

    private function &owned(string $requestId,string $merchantId): array
    {
        $request =& $this->existing($requestId);
        if ($request['merchant_id'] !== $merchantId) throw new DomainException('Application not found');
        return $request;
    }

    private function merchantView(array $request): array
    {
        return [
            'id'=>$request['id'],'business_name'=>$request['business_name'],
            'status'=>$request['status'],'services'=>$request['services'],
            'available_services'=>$request['status']==='PENDING' ? self::SERVICES : [],
        ];
    }

    private function adminView(array $request): array
    {
        return [
            'id'=>$request['id'],'merchant_id'=>$request['merchant_id'],
            'business_name'=>$request['business_name'],'status'=>$request['status'],
            'reviewed_by'=>$request['reviewed_by'],'services'=>$request['services']
        ];
    }

    private static function validateServiceCodes(array $codes): void
    {
        if ($codes === [] || !array_is_list($codes)) {
            throw new InvalidArgumentException('Select at least one service');
        }
        foreach ($codes as $code) {
            if (!is_string($code) || !array_key_exists($code, self::SERVICES)) {
                throw new InvalidArgumentException('Unknown service');
            }
        }
        if (count($codes) !== count(array_unique($codes))) {
            throw new InvalidArgumentException('Duplicate service selection');
        }
    }

    private static function validId(string $id): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D',$id)) {
            throw new InvalidArgumentException('Invalid identifier');
        }
    }
}

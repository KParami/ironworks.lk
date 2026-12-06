<?php

namespace App\Domain\Staff\Support;

/**
 * Staff permission matrix (CFG3-05, FR-ADM-06, docs/planning/07 §3). Deny by default:
 * a permission not listed for any of a staff member's roles is refused.
 * Maker-checker pairs: the proposer needs *.propose / *.draft, the approver *.approve / *.publish,
 * and the approver may never be the maker (enforced in code and by a DB CHECK).
 */
enum StaffPermission: string
{
    case DashboardView = 'dashboard.view';
    case StaffView = 'staff.view';
    case StaffRolesPropose = 'staff.roles.propose';
    case StaffRolesApprove = 'staff.roles.approve';
    case AuditView = 'audit.view';
    case PrivacyManage = 'privacy.manage';
    case ContentDraft = 'content.draft';
    case ContentPublish = 'content.publish';
    case ConfigView = 'config.view';
    case ConfigDraft = 'config.draft';
    case ConfigApprove = 'config.approve';
    case VerificationReview = 'verification.review';
    case ModerationAct = 'moderation.act';
    case SupportCases = 'support.cases';
    case DisputesManage = 'disputes.manage';
    case FinancePrepare = 'finance.prepare';
    case FinanceApprove = 'finance.approve';
    case AnalyticsView = 'analytics.view';
    case SystemHealth = 'system.health';

    /** @return list<self> */
    public static function forRole(StaffRole $role): array
    {
        return match ($role) {
            StaffRole::ContentEditor => [self::DashboardView, self::ContentDraft, self::ConfigView, self::ConfigDraft],
            StaffRole::Publisher => [self::DashboardView, self::ContentPublish, self::ConfigView, self::ConfigApprove],
            StaffRole::Verifier => [self::DashboardView, self::VerificationReview],
            StaffRole::Moderator => [self::DashboardView, self::ModerationAct],
            StaffRole::SupportAgent => [self::DashboardView, self::SupportCases],
            StaffRole::DisputesOfficer => [self::DashboardView, self::DisputesManage],
            StaffRole::FinancePreparer => [self::DashboardView, self::FinancePrepare],
            StaffRole::FinanceApprover => [self::DashboardView, self::FinanceApprove],
            StaffRole::Analyst => [self::DashboardView, self::AnalyticsView],
            StaffRole::TechnicalOperator => [self::DashboardView, self::SystemHealth, self::ConfigView],
            StaffRole::SecurityAdmin => [self::DashboardView, self::StaffView, self::StaffRolesPropose, self::StaffRolesApprove, self::AuditView, self::PrivacyManage],
            // Emergency account: everything, but still never approves its own change (CFG3-04).
            StaffRole::SuperAdmin => self::cases(),
        };
    }

    /**
     * @param  list<string>  $roles
     * @return list<self>
     */
    public static function forRoles(array $roles): array
    {
        $out = [];
        foreach ($roles as $value) {
            $role = StaffRole::tryFrom($value);
            if ($role !== null) {
                foreach (self::forRole($role) as $p) {
                    $out[$p->value] = $p;
                }
            }
        }

        return array_values($out);
    }
}

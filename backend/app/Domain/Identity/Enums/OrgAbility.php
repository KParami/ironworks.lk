<?php

namespace App\Domain\Identity\Enums;

/**
 * What a member may do on behalf of a business (FR-ID-04, docs/planning/07 §2).
 * Deny by default: an ability not listed for a role is refused.
 */
enum OrgAbility: string
{
    case ViewActivity = 'view_activity';
    case EditProfile = 'edit_profile';
    case ActivateRoles = 'activate_roles';
    case ManageMembers = 'manage_members';
    case ManageOwners = 'manage_owners';
    case ManageBilling = 'manage_billing';
    case PostRequests = 'post_requests';
    case SubmitQuotes = 'submit_quotes';
    case ConfirmAwards = 'confirm_awards';
    case UpdateProjects = 'update_projects';
    case UpdateDeliveries = 'update_deliveries';

    /** @return list<self> */
    public static function forRole(OrgRole $role): array
    {
        return match ($role) {
            OrgRole::Owner => self::cases(),
            OrgRole::Manager => [
                self::ViewActivity, self::EditProfile, self::ActivateRoles, self::ManageMembers,
                self::PostRequests, self::SubmitQuotes, self::ConfirmAwards, self::UpdateProjects, self::UpdateDeliveries,
            ],
            OrgRole::QuotationStaff => [self::ViewActivity, self::SubmitQuotes],
            OrgRole::Supervisor => [self::ViewActivity, self::UpdateProjects],
            OrgRole::DeliveryStaff => [self::ViewActivity, self::UpdateDeliveries],
        };
    }
}

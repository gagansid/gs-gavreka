<?php

return [
    'unsupported_locale' => 'This language is not supported.',
    'missing_status' => 'Status was not found.',
    'inactive_status' => 'This status is inactive.',
    'invalid_transition' => 'This status transition is not allowed.',
    'future_schedule' => 'The schedule must be in the future.',
    'status_locked' => 'System statuses must stay active and their codes cannot be changed.',
    'status_delete' => 'System statuses cannot be deleted.',
    'status_used' => 'This status is still in use.',
    'category_type' => 'The category does not match the content type.',
    'record_used' => 'This record is in use. Remove its references first.',
    'owner_delete' => 'The Owner role cannot be deleted.',
    'owner_rename' => 'The Owner role cannot be renamed.',
    'owner_required' => 'At least one active Owner is required.',
    'publish_permission_required' => 'Transitions to Published or Scheduled must use the publication.publish permission.',
    'role_assign_denied' => 'You cannot grant or revoke these roles: :roles. The Owner role can only be managed by an Owner, and other roles only by users who hold all of their permissions.',
    'user_referenced' => 'This user cannot be permanently deleted because they are still referenced by: :references. Deactivate the account or reassign those references first.',
    'user_references' => [
        'content' => 'articles/projects as author',
        'media' => 'media',
        'project_membership' => 'project membership',
        'contact_assignment' => 'contact message assignee',
        'revisions' => 'content version history',
        'audit' => 'record audit columns (created/updated/deleted by)',
    ],
];

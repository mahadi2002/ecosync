-- The audit's follow-up fixes. The audit trail records a rejected sign-up as such, announcements, and people who close or
-- delete their own account.
-- Safe to run twice, keeps all data. A fresh schema.sql import already has it.

SET NAMES utf8mb4;

-- The last four come with 035; listed here so that running this file again after 035 keeps them.
ALTER TABLE account_events MODIFY action ENUM('APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN',
    'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE',
    'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE',
    'RENAME', 'CODE_ON', 'CODE_OFF', 'CODE_RESET') NOT NULL;

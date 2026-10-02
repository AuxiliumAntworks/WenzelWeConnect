<?php
// Explicit expected business states, checked against the existing action service.
return [
 'draft'=>['approval_pending','review'],
 'created'=>['approval_pending','review'],
 'calculation'=>['approval_pending','review'],
 'review'=>['approval_pending','review'],
 'ready'=>['approval_pending','review'],
 'change_requested'=>['approval_pending','review'],
 'approval_pending'=>['approval_pending','review'],
 'approved'=>['approval_pending','review'],
 'sent'=>['approval_pending','review'],
 'accepted'=>['accepted','accepted'],
 'rejected'=>['rejected','rejected'],
 'expired'=>['expired','expired'],
 'cancelled'=>['cancelled','cancelled'],
 'archived'=>['archived','archived'],
 'custom_stage'=>['approval_pending','review'],
];

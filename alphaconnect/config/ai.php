<?php

return [
    'monthly_message_limit' => (int) env('AI_MONTHLY_MESSAGE_LIMIT', 20),
    'message_retention_days' => (int) env('AI_MESSAGE_RETENTION_DAYS', 90),
];
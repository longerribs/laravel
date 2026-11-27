<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$chatService = app(App\Services\AI\AIChatService::class);
$user = App\Models\User::first();
$conv = App\Models\AiConversation::create([
    'tenant_id' => $user->tenant_id,
    'user_id' => $user->id,
    'title' => 'Test chat',
    'provider' => 'gemini',
    'model' => 'gemini-2.5-flash',
]);

$reply = $chatService->reply($conv, 'How does PPPoE billing work?');
echo "AI Reply:\n" . $reply . "\n";

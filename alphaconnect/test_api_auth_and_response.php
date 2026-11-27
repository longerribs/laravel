<?php
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

echo "====================================================\n";
echo "1. Testing Unauthenticated Request (Expect 401)\n";
echo "====================================================\n";

$requestNoAuth = Illuminate\Http\Request::create('/api/ai/chat', 'POST', [
    'message' => 'Hello',
]);
$requestNoAuth->headers->set('Accept', 'application/json');

$responseNoAuth = $kernel->handle($requestNoAuth);
echo "Status: " . $responseNoAuth->getStatusCode() . "\n";
echo "Body: " . $responseNoAuth->getContent() . "\n";
$kernel->terminate($requestNoAuth, $responseNoAuth);

echo "\n====================================================\n";
echo "2. Testing Authenticated via Sanctum Bearer Token\n";
echo "====================================================\n";

$user = App\Models\User::first();
$token = $user->createToken('terminal-test-token')->plainTextToken;
echo "Generated Sanctum Token for User ID {$user->id} ({$user->email}): {$token}\n";

// Step A: Create Conversation
$requestConv = Illuminate\Http\Request::create('/api/ai/conversations', 'POST');
$requestConv->headers->set('Accept', 'application/json');
$requestConv->headers->set('Authorization', 'Bearer ' . $token);

$responseConv = $kernel->handle($requestConv);
echo "\nCreate Conversation Status: " . $responseConv->getStatusCode() . "\n";
echo "Create Conversation Body: " . $responseConv->getContent() . "\n";
$convData = json_decode($responseConv->getContent(), true);
$convId = $convData['id'] ?? null;
$kernel->terminate($requestConv, $responseConv);

// Step B: Send Question to AI Chat
$question = "What is ALPHACONNECT and what does ELARA do?";
echo "\nAsking Question: '{$question}' (Conversation ID: {$convId})\n";

$requestChat = Illuminate\Http\Request::create('/api/ai/chat', 'POST', [
    'conversation_id' => $convId,
    'message' => $question,
]);
$requestChat->headers->set('Accept', 'application/json');
$requestChat->headers->set('Authorization', 'Bearer ' . $token);

$responseChat = $kernel->handle($requestChat);
echo "Chat Status: " . $responseChat->getStatusCode() . "\n";
echo "Chat Response Body:\n" . $responseChat->getContent() . "\n";
$kernel->terminate($requestChat, $responseChat);

echo "\n====================================================\n";
echo "3. Testing Authenticated via Web Session\n";
echo "====================================================\n";

// Authenticate user in session
$sessionStore = $app->make('session')->driver();
$sessionStore->setId('test-session-id-' . time());
$sessionStore->start();
$sessionStore->put('login_web_' . sha1(Illuminate\Auth\SessionGuard::class), $user->id);
$sessionStore->save();

$encrypter = $app->make('encrypter');
$encryptedCookie = $encrypter->encrypt($sessionStore->getId(), false);

$requestSession = Illuminate\Http\Request::create('/api/ai/chat', 'POST', [
    'message' => 'How do I troubleshoot a router in ALPHACONNECT?',
], [
    config('session.cookie') => $encryptedCookie,
]);
$requestSession->headers->set('Accept', 'application/json');

$responseSession = $kernel->handle($requestSession);
echo "Session Chat Status: " . $responseSession->getStatusCode() . "\n";
echo "Session Chat Response Body:\n" . $responseSession->getContent() . "\n";
$kernel->terminate($requestSession, $responseSession);


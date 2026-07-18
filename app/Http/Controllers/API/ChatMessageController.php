<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMessageRequest;
use App\Http\Resources\ChatMessageResource;
use App\Models\ChatSession;
use App\Services\Chat\ChatService;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Chat Messages",
 *     description="Send and retrieve messages within a chat session"
 * )
 */
class ChatMessageController extends Controller
{
    public function __construct(
        private readonly ChatService $chatService,
    ) {}

    /**
     * @OA\Get(
     *     path="/chat-sessions/{id}/messages",
     *     tags={"Chat Messages"},
     *     summary="List chat messages",
     *     description="Returns paginated messages for a chat session ordered by creation time ascending.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Chat session ID",
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         required=false,
     *         description="Page number",
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Paginated chat messages",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="data", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="links", type="object"),
     *             @OA\Property(property="meta", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function index(ChatSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        $messages = $session->messages()
            ->orderBy('created_at')
            ->paginate(20);

        return ChatMessageResource::collection($messages)->response();
    }

    /**
     * @OA\Post(
     *     path="/chat-sessions/{id}/messages",
     *     tags={"Chat Messages"},
     *     summary="Send a chat message",
     *     description="Stores the user message, generates an AI assistant reply, and returns the assistant response.",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Chat session ID",
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"content"},
     *
     *             @OA\Property(property="content", type="string", example="ما هي أفضل الأماكن في دمشق؟"),
     *             @OA\Property(property="place_id", type="integer", nullable=true, example=1),
     *             @OA\Property(property="itinerary_id", type="integer", nullable=true, example=1),
     *             @OA\Property(property="metadata", type="object", nullable=true,
     *                 description="Set behavior_action to place_view or itinerary_add only after a real UI action; IDs alone do not create behavior signals")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Assistant reply generated",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="data", type="object",
     *                 @OA\Property(property="user_message", type="object"),
     *                 @OA\Property(property="assistant_message", type="object")
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(StoreMessageRequest $request, ChatSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        $userMessage = $this->chatService->storeUserMessage($session, $request->validated());

        $recentMessages = $session->messages()
            ->orderBy('created_at')
            ->get();

        $reply = $this->chatService->generateAssistantReply($session, $recentMessages);

        $assistantMessage = $this->chatService->storeAssistantMessage($session, $reply);

        $this->chatService->updateSession($session->fresh(), 2);

        return response()->json([
            'data' => [
                'user_message' => new ChatMessageResource($userMessage),
                'assistant_message' => new ChatMessageResource($assistantMessage),
            ],
        ], 201);
    }
}

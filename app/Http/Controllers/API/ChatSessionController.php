<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChatSessionRequest;
use App\Http\Resources\ChatSessionResource;
use App\Models\ChatSession;
use App\Services\Chat\ChatService;
use Illuminate\Http\JsonResponse;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Chat Sessions",
 *     description="Manage AI chat sessions for the authenticated user"
 * )
 */
class ChatSessionController extends Controller
{
    public function __construct(
        private readonly ChatService $chatService,
    ) {}

    /**
     * @OA\Get(
     *     path="/chat-sessions",
     *     tags={"Chat Sessions"},
     *     summary="List chat sessions",
     *     description="Returns the authenticated user's chat sessions ordered by most recent activity.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Chat sessions list",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="user_id", type="integer", example=1),
     *                     @OA\Property(property="title", type="string", example="New Chat"),
     *                     @OA\Property(property="language", type="string", example="ar"),
     *                     @OA\Property(property="status", type="string", example="active"),
     *                     @OA\Property(property="source", type="string", nullable=true, example="mobile"),
     *                     @OA\Property(property="last_message_at", type="string", format="date-time", nullable=true),
     *                     @OA\Property(property="messages_count", type="integer", example=0),
     *                     @OA\Property(property="metadata", type="object", nullable=true),
     *                     @OA\Property(property="created_at", type="string", format="date-time"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated")
     * )
     */
    public function index(): JsonResponse
    {
        $sessions = auth('api')->user()
            ->chatSessions()
            ->orderByDesc('last_message_at')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => ChatSessionResource::collection($sessions),
        ]);
    }

    /**
     * @OA\Post(
     *     path="/chat-sessions",
     *     tags={"Chat Sessions"},
     *     summary="Create a chat session",
     *     description="Creates a new chat session for the authenticated user.",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=false,
     *         @OA\JsonContent(
     *             @OA\Property(property="title", type="string", nullable=true, example="رحلة إلى دمشق"),
     *             @OA\Property(property="language", type="string", example="ar"),
     *             @OA\Property(property="source", type="string", nullable=true, example="mobile"),
     *             @OA\Property(property="metadata", type="object", nullable=true)
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Chat session created",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function store(StoreChatSessionRequest $request): JsonResponse
    {
        $session = $this->chatService->createSession(
            auth('api')->user(),
            $request->validated()
        );

        return response()->json([
            'data' => new ChatSessionResource($session),
        ], 201);
    }

    /**
     * @OA\Get(
     *     path="/chat-sessions/{id}",
     *     tags={"Chat Sessions"},
     *     summary="Get a chat session",
     *     description="Returns a single chat session without its messages.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Chat session ID",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Chat session details",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function show(ChatSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        return response()->json([
            'data' => new ChatSessionResource($session),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/chat-sessions/{id}",
     *     tags={"Chat Sessions"},
     *     summary="Delete a chat session",
     *     description="Deletes a chat session and all of its messages.",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         required=true,
     *         description="Chat session ID",
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Chat session deleted",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="تم حذف الجلسة.")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthenticated"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function destroy(ChatSession $session): JsonResponse
    {
        $this->authorize('delete', $session);

        $session->delete();

        return response()->json([
            'message' => 'تم حذف الجلسة.',
        ]);
    }
}

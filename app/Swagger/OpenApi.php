<?php

namespace App\Swagger;

use OpenApi\Annotations as OA;

/**
 * @OA\Info(
 *     title="رحلاتي AI — Travel Recommendation API",
 *     version="1.0.0",
 *     description="REST API for the Rehlati AI Syrian travel recommendation system. Provides place discovery, AI-powered personalized recommendations, OTP authentication, itinerary planning, and admin moderation tools."
 * )
 *
 * @OA\Server(
 *     url="http://localhost:8080/api",
 *     description="Local development server"
 * )
 */
class OpenApi
{
}

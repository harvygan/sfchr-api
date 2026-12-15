<?php

return [
    // Keep both gates off until institutional privacy approval and deployment
    // validation have been completed. These values are intentionally not
    // enabled by default in any environment.
    // One explicit switch controls every custom face API route and service.
    // The legacy variable remains a fallback for existing deployments.
    'enabled' => (bool) env('MOBILE_FACE_BIOMETRICS_ENABLED', env('MOBILE_FACE_ATTENDANCE_ENABLED', false)),
    'privacy_approved' => (bool) env('MOBILE_FACE_PRIVACY_APPROVED', false),
    'privacy_notice_version' => (string) env('MOBILE_FACE_PRIVACY_NOTICE_VERSION', '2026-12-v1'),
    'engine_url' => rtrim((string) env('FACE_ENGINE_URL', ''), '/'),
    'engine_token' => (string) env('FACE_ENGINE_TOKEN', ''),
    'challenge_ttl_seconds' => 90,
    'proof_ttl_seconds' => 120,
    'model_version' => (string) env('FACE_MODEL_VERSION', 'opencv-yunet-2023mar+sface-2021dec+minifasnet-v1se-v2'),
];

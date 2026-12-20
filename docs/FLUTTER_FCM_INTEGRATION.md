# Mistri Da — Flutter Partner App FCM Integration Guide

## 1. Authentication
All device token endpoints require Laravel Sanctum authentication with the `mistri` ability and `mistri` role:
- Header: `Authorization: Bearer <sanctum_token>`
- Header: `Accept: application/json`

## 2. Device Token Endpoints

### A. Register / Update Device Token
- **Endpoint:** `POST /api/v1/mistri/device-tokens`
- **Request JSON:**
```json
{
  "fcm_token": "eJ9x...<device_token>",
  "platform": "android",
  "device_id": "android-device-uuid-123",
  "device_name": "Redmi Note 13",
  "app_version": "1.0.0"
}
```
- **Response (`201 Created`):**
```json
{
  "success": true,
  "message": "Device token registered.",
  "data": {
    "id": 12,
    "platform": "android",
    "device_id": "android-device-uuid-123",
    "device_name": "Redmi Note 13",
    "app_version": "1.0.0",
    "is_active": true,
    "last_token_updated_at": "2026-12-20T18:15:00+05:30"
  }
}
```

### B. Rotate / Refresh Token (`FirebaseMessaging.instance.onTokenRefresh`)
- **Endpoint:** `POST /api/v1/mistri/device-tokens/refresh`
- **Request JSON:**
```json
{
  "old_fcm_token": "old_token_optional",
  "new_fcm_token": "new_rotated_fcm_token",
  "platform": "android",
  "device_id": "android-device-uuid-123"
}
```

### C. Remove Token on Logout
- **Endpoint:** `DELETE /api/v1/mistri/device-tokens`
- **Request JSON:**
```json
{
  "fcm_token": "eJ9x...<device_token>"
}
```
*(Or pass `"device_id"`.)*

## 3. FCM HTTP v1 Notification Payload Format
When a Customer creates or is assigned a booking, Mistri Da sends:
- **Notification:**
  - `title`: `"New Booking Request!"`
  - `body`: `"You have received a new booking request for {Service Name} ({Booking Number}) on {Date} at {Time}."`
- **Data Payload (all string values):**
```json
{
  "type": "new_booking",
  "booking_id": "42",
  "booking_number": "BK-261220-ABCDE",
  "service_name": "Switches & Sockets Service",
  "scheduled_date": "20 Dec 2026",
  "scheduled_time": "11:00 AM",
  "deep_link": "https://mistrida.com/partner/bookings?booking=42"
}
```
- **Android Channel:** `mistri_bookings` (`HIGH` priority, `click_action: FLUTTER_NOTIFICATION_CLICK`).

## 4. Deep-Link & Permission Requirements
- **Android 13+ (API 33+):** Request `POST_NOTIFICATIONS` runtime permission (`FirebaseMessaging.instance.requestPermission()`).
- **Foreground & Background Tap:** Read `message.data['booking_id']` (or `type == 'new_booking'`) and navigate directly to the Partner Booking Details screen for `booking_id`.

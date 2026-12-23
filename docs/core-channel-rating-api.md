# Channel ratings for eZWay Connect and other sites (via Core)

The browser on Connect calls Connect's backend, which calls Core, which calls TV.
TV stores every rating, so a person has one rating per channel whether they rate
on ezway.tv, in the apps, or on Connect. Never send the TV API key to a browser.

## TV endpoints (called by Core only)

Base URL: `https://ezway.tv/api/private/core`

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/on-demand/channels/{channel}/rating` | Summary, plus the viewer's own rating |
| POST | `/on-demand/channels/{channel}/rating` | Rate, or change a rating |
| DELETE | `/on-demand/channels/{channel}/rating` | Remove the viewer's rating |

`{channel}` is the channel's `username` (`ezwaytv`) or its numeric `id`.

Headers: `Accept: application/json` and `Authorization: Bearer <Core API key>`,
the same key Core already uses for TV. If the key has a secret, also send
`X-Core-Signature`: the HMAC-SHA256 of the raw request body.

| Field | Rules |
| --- | --- |
| `core_user_id` | Integer. POST and DELETE need this or `connect_user_id`; send both when known |
| `connect_user_id` | Integer |
| `email` | Needed on POST if the person has no TV account yet; best always sent |
| `username`, `first_name`, `last_name` | Optional, used only when a TV account is created |
| `rating` | POST only. Whole number from 1 to 5 |

Core must take the user fields from the signed-in user, never from the browser's
request. TV trusts them, so otherwise anyone could rate as somebody else.

## Response

Same format as `/api/v3/ondemand/{username}/rating`:

```json
{
  "status": true,
  "data": {
    "average": 4.6,
    "count": 128,
    "user_rating": 5,
    "channel_id": 1,
    "can_rate": true,
    "is_owner": false
  },
  "message": "Channel rating"
}
```

| Code | When |
| --- | --- |
| 401 | Core API key (or signature) is missing or wrong |
| 403 | The user owns the channel, or their TV account is banned, disabled or deleted |
| 404 | The channel doesn't exist, is inactive, or is hidden |
| 409 | The email or Connect ID belongs to a TV account linked to a different user |
| 422 | Invalid `rating`, no user ID, or no `email` for a user without a TV account |
| 429 | More than 30 POST/DELETE requests a minute for one user (see `Retry-After`) |

GET and DELETE never create a TV account. The first POST does if none matches.

## What Core needs to add

Three routes behind Core's normal user sign-in, for example
`GET|POST|DELETE /api/tv/channels/{channel}/rating`, each forwarding to TV.
The config key and user property names below are placeholders; use Core's own.

```php
public function __invoke(Request $request, string $channel)
{
    $user = $request->user();

    $payload = array_filter([
        'core_user_id' => $user->id,
        'connect_user_id' => $user->connect_user_id,
        'email' => $user->email,
        'username' => $user->username,
        'first_name' => $user->first_name,
        'last_name' => $user->last_name,
    ]);

    if ($request->isMethod('post')) {
        $payload['rating'] = $request->input('rating');
    }

    $method = strtolower($request->method()); // get, post or delete

    $response = Http::withToken(config('services.tv.key'))
        ->acceptJson()
        ->timeout(12)
        ->{$method}('https://ezway.tv/api/private/core/on-demand/channels/'.rawurlencode($channel).'/rating', $payload);

    return response()->json($response->json(), $response->status());
}
```

## What Connect needs to add

1. Channel cards: `GET https://ezway.tv/api/v3/ondemand` already returns
   `rating: { average, count }` for each channel. It can be up to 5 minutes old.
2. When a user opens the rating control, GET the rating through Core for `user_rating`.
3. Hide the stars if `is_owner` is true; disable them if `can_rate` is false.
4. Tapping a star sends POST. Tapping the current rating again sends DELETE.
5. Update the card from the response, which has the new `average` and `count`.

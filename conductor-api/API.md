# Ambasa Liner — Conductor API

A JSON API for the conductor mobile app. This document is for the developer
building that app — everything below is implemented and live.

**Everything in this API comes from, and feeds back into, one single
source of truth: the Ambasa Liner office system.** The conductor app does
not hold its own database of passengers or parcels — it only reads what the
office has already booked/recorded, and lets the conductor tick status
updates (boarded, not on bus, loaded, arrived) back into that same system.
Office staff (frontdesk/manager/admin/superadmin) see those ticks instantly
on their side, and vice versa.

A conductor's login account — username and password — is created by a
superadmin/admin/manager inside the office system, under
**Staff → Conductors**. There is no separate signup for the app.

**This API never exposes money.** No fares, prices, amounts, payment
status, revenue or sales figures appear anywhere in it — a conductor's job
is what happens on the bus (who's on board, what's loaded), not finances.
Collecting an outstanding fare balance is an office-side action only.

## How the two workflows work end to end

**Passengers:** for every passenger on the conductor's assigned bus, the
conductor can tick:
- **Boarded** — passenger is physically on the bus.
- **Not on bus** — passenger isn't travelling (no-show, cancelled, etc.) —
  this *requires* a short reason, and that reason is what shows up on the
  office's reports so staff/management know why a paid seat went empty.
- **Alighted** — passenger got off partway through the route (at a stop
  before the final destination).

**Parcels — a two-step handoff, not one:**
1. The conductor ticks a parcel **loaded** once it's physically placed on
   the bus at the sending office.
2. When the bus reaches the parcel's destination office, the conductor ticks
   it **arrived**. This only tells the *destination office's staff*,
   in-system, that the parcel is on the bus and ready to be received — it
   does **not** notify the sender or recipient yet.
3. Office staff (usually frontdesk) at that destination office then
   physically take the parcel off the bus and mark it **received** in the
   office system (a separate action on the office side, not part of this
   API). **That** step is what automatically sends SMS to both the sender
   and the recipient confirming the parcel has arrived and is ready for
   pickup.

So: conductor ticks *loaded* → conductor ticks *arrived* (internal alert to
that office only) → frontdesk ticks *received* (this is what actually
notifies the sender and the recipient by SMS). The conductor app only ever
does the first two steps.

Base URL:

```
https://ambasaliners.com/api/v1/conductor
```

All requests and responses use JSON. Send `Content-Type: application/json`
on every POST.

---

## 1. Authentication

### Login

```
POST /api/v1/conductor/login
```

Body:
```json
{ "username": "john", "password": "their-password" }
```

The `username` and `password` are exactly what the office issued the conductor —
the same credentials they'd use to sign in on the conductor web page.

Response `200`:
```json
{
  "token": "a94f...64 hex chars...",
  "expires_at": "2026-12-27 10:00:00",
  "refresh_token": "b71c...64 hex chars...",
  "refresh_expires_at": "2027-03-26 10:00:00",
  "conductor": { "id": 11, "name": "Karanja Mwangi" },
  "bus": { "id": 4, "name": "Bus 4", "plate_number": "KDA 123B" }
}
```

`bus` is `null` if this conductor hasn't been assigned to a bus yet.

Response `401` if the username/password is wrong:
```json
{ "error": "Invalid username or password." }
```

Store `token` on the device and send it on every other request:

```
Authorization: Bearer a94f...64 hex chars...
```

`token` is a **short-lived access token — it expires after 24 hours.** Store
`refresh_token` too; use it to get a new `token` (see below) instead of
asking the conductor to log in again every day.

### Refresh the access token

```
POST /api/v1/conductor/refresh
```
Body:
```json
{ "refresh_token": "b71c...64 hex chars..." }
```
Response `200` — a brand new access token **and** a new refresh token (the
old refresh token stops working the moment this call succeeds, so always
overwrite both stored values with the response):
```json
{
  "token": "c82d...64 hex chars...",
  "expires_at": "2026-12-28 10:00:00",
  "refresh_token": "d93e...64 hex chars...",
  "refresh_expires_at": "2027-03-27 10:00:00"
}
```
Response `401` if the refresh token is wrong, already used, or has expired
(90 days since it was issued) — log in again with username/password in that
case:
```json
{ "error": "Invalid or expired refresh token." }
```

No password is needed for this call — call it proactively (e.g. once a day,
or right after any request comes back `401`) so the conductor is never
dropped back to the login screen while their refresh token is still valid.

### Logout

```
POST /api/v1/conductor/logout
```
Requires the `Authorization` header. Invalidates the token. Response:
```json
{ "ok": true }
```

### Who am I / which bus am I on

```
GET /api/v1/conductor/me
```
Response `200`:
```json
{
  "conductor": { "id": 11, "name": "Karanja Mwangi" },
  "bus": { "id": 4, "name": "Bus 4", "plate_number": "KDA 123B" }
}
```


---

## 2. Trips

### Today's trip(s) on my assigned bus

```
GET /api/v1/conductor/trips
```
Response `200`:
```json
{
  "trips": [
    {
      "id": 37,
      "origin": "Nairobi",
      "destination": "Moyale",
      "travel_date": "2026-12-21",
      "departure_time": "19:30:00",
      "status": "scheduled",
      "passenger_count": 23,
      "parcel_count": 4
    }
  ]
}
```

Only trips on the bus this conductor is currently assigned to are returned.
If they aren't assigned to a bus, `trips` is an empty array.

---

## 3. Passengers (manifest)

### List passengers on a trip

```
GET /api/v1/conductor/trips/{trip_id}/passengers
```
Response `200`:
```json
{
  "passengers": [
    {
      "id": 501,
      "seat_label": "11A",
      "seat_number": 19,
      "passenger_name": "Jane Wambui",
      "phone": "0712345678",
      "pnr": "PNR4F8A2C",
      "receipt_number": "BC37",
      "pickup_point": "Nairobi",
      "dropoff_point": "Moyale",
      "boarded": 0,
      "absent_reason": null,
      "alighted_at": null,
      "channel": "online",
      "drop_off_office_name": "Moyale Office"
    }
  ]
}
```
`channel` is either `"online"` (booked on the website) or `"office"` (booked at an office by staff) — show this clearly next to each passenger in the app.

`404` if `trip_id` isn't on this conductor's assigned bus.

### Mark a passenger boarded / not boarded
```
POST /api/v1/conductor/passengers/{id}/boarded
```
Body:
```json
{ "boarded": true }
```
Response:
```json
{ "ok": true, "boarded": true }
```

### Mark a passenger alighted / not alighted (dropped off along the route)

```
POST /api/v1/conductor/passengers/{id}/alighted
```
Body:
```json
{ "alighted": true }
```
Response:
```json
{ "ok": true, "alighted": true }
```
Send `"alighted": false` to undo (clears the alighted time).

### Mark a passenger not on the bus (with a reason)

Use this when a booked passenger simply isn't travelling — a no-show, they
cancelled in person, boarded a different bus, etc. It's separate from
`boarded`/`alighted`: it records **why** they're missing, and that reason
shows up on the office's reports.

```
POST /api/v1/conductor/passengers/{id}/absent
```
Body:
```json
{ "reason": "No-show, never arrived at the stage" }
```
Response:
```json
{ "ok": true, "absent_reason": "No-show, never arrived at the stage" }
```
`422` if `reason` is missing or empty. This also clears `boarded` back to
`false` for that passenger. Marking a passenger `boarded: true` afterwards
clears the reason again.

---

## 4. Parcels

### List parcels on a trip

```
GET /api/v1/conductor/trips/{trip_id}/parcels
```
Response `200`:
```json
{
  "parcels": [
    {
      "id": 88,
      "parcel_code": "AML-261221-93F2A",
      "item_name": "Documents",
      "sender_name": "Amina Noor",
      "sender_phone": "0722333444",
      "recipient_name": "Hassan Ali",
      "recipient_phone": "0733444555",
      "destination_office_id": 3,
      "conductor_loaded_at": null,
      "conductor_arrived_at": null
    }
  ]
}

```
`404` if `trip_id` isn't on this conductor's assigned bus.

### Mark a parcel loaded onto the bus

```
POST /api/v1/conductor/parcels/{id}/loaded
```

Body:
```json
{ "loaded": true }
```

Response:
```json
{ "ok": true, "loaded": true }
```

### Mark a parcel arrived (bus has reached the destination office)

```
POST /api/v1/conductor/parcels/{id}/arrived
```
Body:
```json
{ "arrived": true }
```
Response:
```json
{ "ok": true, "arrived": true }
```
When marked arrived, the destination office automatically gets an in-system
notification that the parcel is on the bus and ready to receive. This is the
handoff point to the office side — the conductor's job ends here.

This does **not** send the customer-facing "your parcel has arrived" SMS.
That only goes out once a staff member at the destination office physically
receives the parcel and marks it **received** in the office system (not an
API call the conductor app makes — it's an action office staff take on
their own screen). Receiving it is what triggers two separate SMS messages:
one to the **sender** and one to the **recipient**, both confirming the
parcel has arrived and giving a contact number for pickup enquiries.

---

## 5. Errors

All errors return a JSON body `{ "error": "message" }` with one of these
HTTP status codes:

| Status | Meaning |
|---|---|
| 401 | Missing/invalid/expired token, or wrong username/password on login |
| 404 | The trip/passenger/parcel doesn't exist, or doesn't belong to this conductor's assigned bus |
| 422 | Missing required fields in the request body |

---

## 6. Notes for the app developer

- A conductor is assigned to exactly one bus at a time, set by a
  superadmin/admin/manager in the office system. The API only ever exposes
  that one bus's trips, passengers and parcels — there's no way to query
  another bus's data with a conductor token.
- Dates/times are in the Africa/Nairobi timezone, formatted
  `YYYY-MM-DD HH:MM:SS`.
- `trips` only returns **today's** trips. If the conductor needs to see
  tomorrow's assignment early, that isn't exposed yet — ask the office.

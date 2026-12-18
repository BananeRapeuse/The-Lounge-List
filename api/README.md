# API

Docs:

- `GET /api/docs`
- `GET /api/docs.php`

Endpoints:

- `GET /api/v2/demons/listed/?name=Level%20Name`
- `GET /api/v2/demons/listed/?level_id=12345`
- `GET /api/v2/demons/listed/?tag=Collab`
- `GET /api/listed/?level_id=12345`
- `GET /api/levels/12345`
- `GET /api/v2/demons/`
- `GET /api/v2/demons/{id}/`
- `GET /api/v1/records/`
- `GET /api/v1/players/`
- `GET /api/v1/players/ranking/`
- `GET /api/v1/list_information/`
- `GET /api/v1/tll/levels/`

## Geometry Dash mod

`GET /api/v1/tll/levels/` returns a `lists` object containing `main`,
`challenge`, and `platformer` arrays. Each entry has integer `level_id`
(the Geometry Dash ID), integer `position`, and string `name`.
Entries are ordered by position. In-Completion entries and entries without a
valid positive 32-bit Geometry Dash ID are omitted.

An optional `level_id` query parameter restricts the response to matching
entries across these three lists. Invalid IDs return HTTP 422. The endpoint
is read-only and uses the existing API rate limit and access configuration.

## Tags

Levels can carry custom tags (created by list editors in the admin panel).

- Every demon payload contains a `tags` array: `[{"id": 1, "name": "Collab", "color": "#e74c3c"}]`
- Filter demons by tag with `?tag=Collab` (exact tag name, case-insensitive) on any demon listing endpoint.

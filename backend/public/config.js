/* Production: deploy web/ at the SAME HTTPS origin as Laravel /api/v1 and leave empty.
   Local preview on http://127.0.0.1:8080 auto-selects http://127.0.0.1:8000.
   For other development origins, assign an HTTPS API origin. Never place API keys here. */
window.VERTEX_API_ORIGIN = '';

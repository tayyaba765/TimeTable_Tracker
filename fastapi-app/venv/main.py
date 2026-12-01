"""Entry-point shim so running uvicorn from either fastapi-app/ or fastapi-app/venv/ works."""
import os
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
if ROOT not in sys.path:
    sys.path.insert(0, ROOT)

from main import app  # noqa: E402,F401

"""Parse the nested response returned by imaplib.getquotaroot."""
import re

def storage_quota(data):
    if not isinstance(data, (list, tuple)) or len(data) != 2:
        raise ValueError("Expected QUOTAROOT and QUOTA response lists")
    rows = data[1]
    if not isinstance(rows, (list, tuple)):
        raise ValueError("Expected QUOTA response list")
    matches = []
    for row in rows:
        if not isinstance(row, bytes):
            continue
        match = re.search(rb"\bSTORAGE\s+(\d+)\s+(\d+)\b", row)
        if match:
            matches.append(tuple(int(x) for x in match.groups()))
    if len(matches) != 1:
        raise ValueError("Expected exactly one STORAGE quota")
    return matches[0]

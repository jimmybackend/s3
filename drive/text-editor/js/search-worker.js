class RegexSearchWorker {
    static find({ data }) {
        try {
            const expression = new RegExp(data.pattern, data.caseSensitive ? 'gu' : 'giu');
            const results = [];
            for (const match of data.text.matchAll(expression)) {
                if (match[0].length) results.push({ start: match.index, end: match.index + match[0].length });
                if (results.length === 1000) break;
            }
            self.postMessage({ results });
        } catch (error) {
            self.postMessage({ error: error.message });
        }
    }
}

self.onmessage = RegexSearchWorker.find;

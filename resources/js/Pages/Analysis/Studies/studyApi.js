// studyApi.js — how the three document loaders reach the server
// ─────────────────────────────────────────────────────────────────
// A study is reached in one of two ways:
//   • by its id        — a signed-in user (the study pages)               → the ap.studies.* addresses
//   • by { token }     — somebody who opened a share link (Shared.vue)    → the shared.* addresses
// A share link is read-only: it only loads (GET). It sends no document and saves nothing — the server
// works from the saved study — so the shared side has no save and no calculation-on-typed-data address at all.
import axios from 'axios'

export const isShared = (ctx) => !!ctx && typeof ctx === 'object' && !!ctx.token

/** Load one document with its first figures. doc: 'plan' | 'fin' | 'var' */
export function openDoc(ctx, doc) {
    return axios.get(isShared(ctx) ? route(`shared.${doc}`, ctx.token) : route(`ap.studies.${doc}`, ctx))
}

/** The live figures of a document. Signed-in: the document on the screen is sent. Shared: only the parts wanted. */
export function calcDoc(ctx, doc, body) {
    if (isShared(ctx)) {
        return axios.get(route(`shared.${doc}.calc`, ctx.token), { params: { parts: body.parts || [] } })
    }
    return axios.post(route(`ap.studies.${doc}.calc`, ctx), body)
}

/** Start a file download without leaving the page (the browser's own download, so a long name or an Arabic name is handled by it). */
export function downloadFile(url) {
    const a = document.createElement('a')
    a.href = url
    a.rel = 'noopener'
    a.style.display = 'none'
    document.body.appendChild(a)
    a.click()
    a.remove()
}

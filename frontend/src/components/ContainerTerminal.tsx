import { useEffect, useRef, useState } from "react";
import { Terminal } from "xterm";
import { FitAddon } from "xterm-addon-fit";
import "xterm/css/xterm.css";

export default function ContainerTerminal({ agentId, containerName, displayName, mode = "shell", clearSignal = 0 }: { agentId: string; containerName: string; displayName?: string; mode?: "shell" | "logs"; clearSignal?: number }) {
    const rootRef = useRef<HTMLDivElement>(null);
    const xtermRef = useRef<Terminal | null>(null);
    const [status, setStatus] = useState("Disconnected");
    useEffect(() => {
        if (!rootRef.current || !agentId || !containerName) return;
        const terminal = new Terminal({ cursorBlink: true, fontSize: 13, convertEol: false, scrollback: mode === "logs" ? 100000 : 3000 });
        xtermRef.current = terminal;
        const fit = new FitAddon(); terminal.loadAddon(fit); terminal.open(rootRef.current); fit.fit();
        const protocol = window.location.protocol === "https:" ? "wss" : "ws";
        const ws = new WebSocket(`${protocol}://${window.location.host}/ws/terminal`);
        let sessionId: string | null = null;
        const requestId = () => crypto.randomUUID?.() ?? `${Date.now()}-${Math.random()}`;
        ws.onopen = () => { setStatus(mode === "logs" ? "Streaming logs" : "Connected"); ws.send(JSON.stringify({ type: "terminal:open", request_id: requestId(), payload: { agent_id: agentId, container_name: containerName, mode, cols: terminal.cols, rows: terminal.rows } })); };
        ws.onmessage = (event) => { try { const msg = JSON.parse(event.data); if (msg.type === "terminal:opened") { sessionId = msg.payload?.session_id; terminal.focus(); } else if (msg.type === "terminal:output") terminal.write(msg.payload?.data ?? ""); else if (msg.type === "terminal:error") terminal.write(`\r\n\x1b[31m${msg.payload?.message ?? "Terminal error"}\x1b[0m\r\n`); } catch { terminal.write(event.data); } };
        ws.onerror = () => setStatus("Error"); ws.onclose = () => setStatus("Disconnected");
        const input = terminal.onData((data) => { if (ws.readyState === WebSocket.OPEN && sessionId) ws.send(JSON.stringify({ type: "terminal:input", request_id: requestId(), payload: { session_id: sessionId, data } })); });
        const resize = () => { fit.fit(); if (ws.readyState === WebSocket.OPEN && sessionId) ws.send(JSON.stringify({ type: "terminal:resize", request_id: requestId(), payload: { session_id: sessionId, cols: terminal.cols, rows: terminal.rows } })); };
        window.addEventListener("resize", resize);
        return () => { window.removeEventListener("resize", resize); input.dispose(); if (sessionId && ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify({ type: "terminal:close", payload: { session_id: sessionId, reason: "container_settings_closed" } })); ws.close(); terminal.dispose(); xtermRef.current = null; };
    }, [agentId, containerName, mode]);
    useEffect(() => { if (mode === "logs") xtermRef.current?.clear(); }, [clearSignal, mode]);
    return <div><div style={{ color: "var(--text-color)", marginBottom: 6 }}>{status} — {displayName ?? containerName}</div><div ref={rootRef} tabIndex={0} onClick={() => rootRef.current?.querySelector<HTMLTextAreaElement>(".xterm-helper-textarea")?.focus()} style={{ height: 260, background: "#000", padding: 8, overflow: "hidden" }} /></div>;
}

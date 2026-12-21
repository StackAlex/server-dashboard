import { useEffect, useState } from "react";
import { Play, SquarePlus, Square, Pause, RotateCw, Trash2, X, Settings2 } from "lucide-react";
import { allContainers, createContainer, containerAction, deleteContainer, allImages, pullImage, updateContainer } from "../api/docker";
import ContainerTerminal from "../components/ContainerTerminal";

type Container = any;

const KRUZKABOT_COMPOSE = `services:
  mongodb:
    image: mongo:8
    restart: unless-stopped
    volumes:
      - kruzkabot_mongo_data:/data/db
    healthcheck:
      test: ["CMD-SHELL", "mongosh --quiet --eval \\\"db.adminCommand('ping').ok\\\" | grep 1"]
      interval: 10s
      timeout: 5s
      retries: 10

  redis:
    image: redis:7.4-alpine
    restart: unless-stopped
    volumes:
      - kruzkabot_redis_data:/data
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 10s
      timeout: 5s
      retries: 10

  bot:
    image: kruzkacoffee/kruzkabot:latest
    container_name: kruzkabot
    restart: unless-stopped
    environment:
      DISCORD_TOKEN: \${DISCORD_TOKEN}
      DISCORD_CLIENT_ID: \${DISCORD_CLIENT_ID}
      DISCORD_GUILD_ID: \${DISCORD_GUILD_ID}
      MONGODB_URI: mongodb://mongodb:27017/kruzka
      REDIS_URL: redis://redis:6379
      TEMP_ROOM_PREFIX: \${TEMP_ROOM_PREFIX:-Room}
      TEMP_ROOM_USER_LIMIT: \${TEMP_ROOM_USER_LIMIT:-0}
    depends_on:
      mongodb:
        condition: service_healthy
      redis:
        condition: service_healthy

volumes:
  kruzkabot_mongo_data:
  kruzkabot_redis_data:
`;

const KRUZKABOT_ENV_TEMPLATE = `DISCORD_TOKEN=
DISCORD_CLIENT_ID=
DISCORD_GUILD_ID=
TEMP_ROOM_PREFIX=Room
TEMP_ROOM_USER_LIMIT=0`;

export default function Docker_page() {
    const [containers, setContainers] = useState<Container[]>([]);
    const [showForm, setShowForm] = useState(false);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState("");
    const [images, setImages] = useState<any[]>([]);
    const [imageName, setImageName] = useState("");
    const [selectedContainer, setSelectedContainer] = useState<Container | null>(null);
    const [proxyEnabled, setProxyEnabled] = useState(false);
    const [environmentText, setEnvironmentText] = useState("");
    const [terminalMode, setTerminalMode] = useState<"shell" | "logs">("shell");
    const [logsClearSignal, setLogsClearSignal] = useState(0);
    const [composeMode, setComposeMode] = useState(false);
    const [composeTemplate, setComposeTemplate] = useState<"custom" | "kruzkabot">("custom");
    const [form, setForm] = useState({
        name: "", image: "", project_path: "", ports: "", volumes: "",
        restart_policy: "unless-stopped", environment: "", compose_yaml: "",
    });

    useEffect(() => { document.title = "Dashboard | Docker"; loadContainers(); loadImages(); }, []);

    async function loadContainers() {
        try {
            setLoading(true);
            const response = await allContainers();
            setContainers(response.data?.containers ?? []);
        } catch (e: any) {
            setError(e.response?.data?.error ?? "Не удалось загрузить контейнеры");
        } finally { setLoading(false); }
    }

    async function loadImages() {
        try { setImages((await allImages()).data); } catch { setImages([]); }
    }

    async function pull() {
        if (!imageName.trim()) return;
        try { await pullImage({ image: imageName.trim() }); setImageName(""); await loadImages(); }
        catch (e: any) { setError(e.response?.data?.message ?? e.response?.data?.error ?? "Не удалось загрузить образ"); }
    }

    async function submit(event: React.FormEvent) {
        event.preventDefault();
        setError("");
        const environment = form.environment.split("\n").map((line) => line.trim()).filter(Boolean).map((line) => {
            const index = line.indexOf("=");
            return { name: index >= 0 ? line.slice(0, index).trim() : line, value: index >= 0 ? line.slice(index + 1) : "" };
        });
        if (composeTemplate === "kruzkabot") {
            const values = Object.fromEntries(environment.map((item) => [item.name, item.value]));
            if (!values.DISCORD_TOKEN || !values.DISCORD_CLIENT_ID) {
                setError("Для KruzkaBot укажите DISCORD_TOKEN и DISCORD_CLIENT_ID");
                return;
            }
        }
        try {
            await createContainer({
                ...form,
                compose_yaml: composeMode ? form.compose_yaml : null,
                project_path: form.project_path || form.name,
                ports: form.ports.split("\n").map((v) => v.trim()).filter(Boolean),
                volumes: form.volumes.split("\n").map((v) => v.trim()).filter(Boolean),
                environment,
            });
            setShowForm(false);
            setComposeMode(false);
            setComposeTemplate("custom");
            setForm({ name: "", image: "", project_path: "", ports: "", volumes: "", restart_policy: "unless-stopped", environment: "", compose_yaml: "" });
            await loadContainers();
        } catch (e: any) { setError(e.response?.data?.message ?? e.response?.data?.error ?? "Не удалось создать контейнер"); }
    }

    async function action(id: number, name: string) {
        try { await containerAction(id, name); await loadContainers(); }
        catch (e: any) { setError(e.response?.data?.message ?? "Операция не выполнена"); }
    }

    async function remove(id: number) {
        if (!window.confirm("Удалить контейнер и его папку проекта?")) return;
        try { await deleteContainer(id); await loadContainers(); }
        catch (e: any) { setError(e.response?.data?.message ?? "Не удалось удалить контейнер"); }
    }

    function openSettings(container: Container) {
        setSelectedContainer(container);
        setProxyEnabled(Boolean(container.use_proxy));
        setEnvironmentText((container.environment ?? []).map((item: any) => `${item.name}=${item.value ?? ""}`).join("\n"));
        setTerminalMode("shell");
        setLogsClearSignal(0);
    }

    async function saveSettings(event: React.FormEvent) {
        event.preventDefault();
        if (!selectedContainer) return;
        const environment = environmentText.split("\n").map((line) => line.trim()).filter(Boolean).map((line) => {
            const index = line.indexOf("=");
            return { name: index >= 0 ? line.slice(0, index).trim() : line, value: index >= 0 ? line.slice(index + 1) : "" };
        });
        try {
            await updateContainer(selectedContainer.id, { use_proxy: proxyEnabled, environment });
            setSelectedContainer(null);
            await loadContainers();
        } catch (e: any) { setError(e.response?.data?.message ?? e.response?.data?.error ?? "Не удалось сохранить настройки"); }
    }

    return <section className="page" id="docker">
        <h1>Docker</h1>
        <div className="docker_window">
            <div className="docker_actions">
                <button className="docker_action btn_icon" onClick={() => setShowForm(true)}><SquarePlus size={18}/>Add Container</button>
                <button className="docker_action btn_icon" onClick={loadContainers}><RotateCw size={18}/>Update</button>
            </div>
            {error && <p role="alert" className="docker_error">{error}</p>}
            <div className="docker_pull">
                <input placeholder="Image (nginx:latest или ghcr.io/user/image:tag)" value={imageName} onChange={(e) => setImageName(e.target.value)} />
                <button className="docker_action btn_icon" onClick={pull}>Pull image</button>
            </div>
            {images.length > 0 && <><h3 className="table_title"><span className="tablename">🖼 Images</span></h3>
                <table className="table_containers"><thead><tr><th>Repository</th><th>Tag</th><th>Status</th><th>Digest</th></tr></thead><tbody>
                    {images.map((image) => <tr key={image.id}><td>{image.repository}</td><td>{image.tag}</td><td>{image.status}</td><td>{image.digest ?? "-"}</td></tr>)}
                </tbody></table></>}
            <h3 className="table_title"><span className="tablename">📦 Containers</span></h3>
            <table className="table_containers"><thead><tr><th>Name</th><th>Image</th><th>Status</th><th>State</th><th>Actions</th></tr></thead>
                <tbody>{loading ? <tr><td colSpan={5}>Loading...</td></tr> : containers.map((container) => <tr key={container.id}>
                    <td>{container.name}</td><td>{container.image}</td><td>{container.status ?? "-"}</td><td>{container.state ?? "-"}</td>
                    <td><div className="docker_actions_container">
                        <button className="docker_action btn_icon" title="Start" onClick={() => action(container.id, "start")}><Play size={16}/></button>
                        <button className="docker_action btn_icon" title="Stop" onClick={() => action(container.id, "stop")}><Square size={16}/></button>
                        <button className="docker_action btn_icon" title="Restart" onClick={() => action(container.id, "restart")}><Pause size={16}/></button>
                        <button className="docker_action btn_icon" title="Settings" onClick={() => openSettings(container)}><Settings2 size={16}/></button>
                        <button className="docker_action btn_icon" title="Remove" onClick={() => remove(container.id)}><Trash2 size={16}/></button>
                    </div></td>
                </tr>)}</tbody>
            </table>
        </div>
        {showForm && <div id="popup"><form className={`popup_window pbody${composeMode ? " compose_popup" : ""}`} onSubmit={submit}>
            <div className="phead"><h2>New container</h2><button type="button" onClick={() => { setShowForm(false); setComposeMode(false); setComposeTemplate("custom"); }}><X/></button></div>
            <div className="pbody">
                <label className="docker_compose_toggle">
                    <input type="checkbox" checked={composeMode} onChange={(e) => setComposeMode(e.target.checked)} />
                    Use docker-compose.yml
                </label>
                <input required placeholder={composeMode ? "Project/primary container name (kruzkabot)" : "Container name"} value={form.name} onChange={(e) => setForm({...form, name: e.target.value})}/>
                {!composeMode && <input required placeholder="Image (nginx:latest)" value={form.image} onChange={(e) => setForm({...form, image: e.target.value})}/>}
                {composeMode && <select value={composeTemplate} onChange={(e) => {
                    const value = e.target.value as "custom" | "kruzkabot";
                    setComposeTemplate(value);
                    if (value === "kruzkabot") {
                        setForm((current) => ({ ...current, name: "kruzkabot", project_path: "kruzkabot", image: "", compose_yaml: KRUZKABOT_COMPOSE, environment: KRUZKABOT_ENV_TEMPLATE }));
                    }
                }}>
                    <option value="custom">Custom Compose project</option>
                    <option value="kruzkabot">KruzkaBot + MongoDB + Redis</option>
                </select>}
                {composeMode && <textarea required rows={12} placeholder={'Paste docker-compose.yml here\n\nservices:\n  bot:\n    image: ...'} value={form.compose_yaml} onChange={(e) => setForm({...form, compose_yaml: e.target.value})}/>}
                {composeMode && composeTemplate === "kruzkabot" && <small className="docker_compose_hint">MongoDB и Redis будут созданы автоматически в отдельной Compose-сети. Используется готовый Docker-образ бота, поэтому Dockerfile на сервере не нужен.</small>}
                <input placeholder="Project folder (optional)" value={form.project_path} onChange={(e) => setForm({...form, project_path: e.target.value})}/>
                {!composeMode && <input placeholder="Ports, one per line: 8080:80" value={form.ports} onChange={(e) => setForm({...form, ports: e.target.value})}/>}
                {!composeMode && <textarea placeholder="Volumes, one per line" value={form.volumes} onChange={(e) => setForm({...form, volumes: e.target.value})}/>}
                <textarea placeholder="Environment, one per line: KEY=value" value={form.environment} onChange={(e) => setForm({...form, environment: e.target.value})}/>
                <select value={form.restart_policy} onChange={(e) => setForm({...form, restart_policy: e.target.value})}><option>unless-stopped</option><option>always</option><option>on-failure</option><option>no</option></select>
                <button className="btn_icon" type="submit">Create</button>
            </div>
        </form></div>}
        {selectedContainer && <div id="popup"><form className="popup_window pbody" onSubmit={saveSettings}>
            <div className="phead"><h2>Container: {selectedContainer.name}</h2><button type="button" onClick={() => setSelectedContainer(null)}><X/></button></div>
            <div className="pbody">
                <label><input type="checkbox" checked={proxyEnabled} onChange={(e) => setProxyEnabled(e.target.checked)} /> Use proxy (Docker_Proxy_URL)</label>
                <textarea placeholder="Environment, one per line: KEY=value" value={environmentText} onChange={(e) => setEnvironmentText(e.target.value)} />
                <button className="btn_icon" type="submit">Save settings</button>
                <div style={{ display: "flex", gap: 8 }}>
                    <button type="button" className="btn_icon" onClick={() => setTerminalMode("shell")}>Terminal</button>
                    <button type="button" className="btn_icon" onClick={() => setTerminalMode("logs")}>Logs</button>
                    {terminalMode === "logs" && <button type="button" className="btn_icon" onClick={() => setLogsClearSignal((value) => value + 1)}>Clear view</button>}
                </div>
                <ContainerTerminal agentId={selectedContainer.agent?.agent_id ?? ""} containerName={selectedContainer.docker_id || selectedContainer.name} displayName={selectedContainer.name} mode={terminalMode} clearSignal={logsClearSignal} />
            </div>
        </form></div>}
    </section>;
}

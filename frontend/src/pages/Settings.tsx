import { useEffect, useState } from "react";
import { getSettings, getDockerRegistries, connectDockerRegistry } from "../api/settings";
import { SaveSettings } from "../api/settings"

import {
    ServerCog,
    UserRoundCog,
    UserPen,
    Save,
} from "lucide-react";
import ListSelect_By_StackAlex from "../components/ui/ListSelect_By_StackAlex/ListSelect_By_StackAlex";
import Toggle_By_StackAlex from '../components/ui/Toggle_By_StackAlex/Toggle_By_StackAlex';

interface ServerSetting {
    id: number;
    settings: string;
    value: string[] | null;
    type: "input" | "toggle" | "one_select" | "multi_select";
    options?: string[];
}

export default function Settings() {
    useEffect(() => {
        document.title = "Dashboard | Settings";
    }, []);

    const [settingsServer, setSettingsServer] = useState<ServerSetting[]>([]);
    const [settings, setSettings] = useState<Record<string, string[]>>({});
    const [registries, setRegistries] = useState<any[]>([]);
    const [registry, setRegistry] = useState({ name: "Docker Hub", registry_url: "docker.io", username: "", token: "" });
    const [registryMessage, setRegistryMessage] = useState("");

    useEffect(() => {
        const loadSettings = async () => {
            try {
                const response = await getSettings();

                setSettingsServer(response.data.settingsServer);

                // Заполняем локальное состояние текущими значениями
                const values: Record<string, string[]> = {};

                response.data.settingsServer.forEach((setting: ServerSetting) => {
                    values[setting.settings] = setting.value ?? [];
                });

                setSettings(values);
            } catch (error) {
                console.error("Failed to load settings:", error);
            }
        };

        loadSettings();
    }, []);

    useEffect(() => {
        getDockerRegistries().then((response) => setRegistries(response.data)).catch(() => undefined);
    }, []);

    async function saveRegistry(event: React.FormEvent) {
        event.preventDefault();
        setRegistryMessage("");
        try {
            await connectDockerRegistry(registry);
            setRegistry({ ...registry, token: "" });
            setRegistryMessage("Подключение отправлено агенту");
            setRegistries((await getDockerRegistries()).data);
        } catch (error: any) {
            setRegistryMessage(error.response?.data?.message ?? "Не удалось подключить Registry");
        }
    }

    const handleSettingChange = (
        settingName: string,
        value: string[]
    ) => {
        setSettings(prev => ({
            ...prev,
            [settingName]: value,
        }));
    };

    async function SaveServerSettings(data: Record<string, string[]>) {
        try {
            const response = await SaveSettings("server", data);

            if (!response.data.success) {
                throw new Error("Error");
            }

            window.location.reload();
        } catch (error) {
            console.error(error);
        }
    }

    return (
        <section id="settings" className="page">
            <div className="window_all_settings">

                {/* USER SETTINGS */}
                <div className="settings_group">
                    <h2 className="title_icon">
                        <UserRoundCog size={45} />
                        User settings
                    </h2>

                    <form className="input_icon">
                        <label htmlFor="username">
                            Username
                        </label>

                        <input
                            id="username"
                            type="text"
                            placeholder="Username"
                        />

                        <br />

                        <label htmlFor="email">
                            Email
                        </label>

                        <input
                            id="email"
                            type="email"
                            placeholder="Email"
                        />

                        <br />

                        <button
                            type="submit"
                            className="btn_icon"
                        >
                            <Save size={18} />
                            Save
                        </button>
                    </form>
                    <form className="input_icon" onSubmit={saveRegistry}>
                        <h3>Docker Registry</h3>
                        <input placeholder="Registry URL (docker.io или ghcr.io)" value={registry.registry_url} onChange={(e) => setRegistry({...registry, registry_url: e.target.value})} />
                        <input placeholder="Account name" value={registry.name} onChange={(e) => setRegistry({...registry, name: e.target.value})} />
                        <input placeholder="Username" value={registry.username} onChange={(e) => setRegistry({...registry, username: e.target.value})} />
                        <input type="password" placeholder="Access token" value={registry.token} onChange={(e) => setRegistry({...registry, token: e.target.value})} required />
                        <button type="submit" className="btn_icon"><Save size={18}/>Connect Docker Registry</button>
                        {registryMessage && <span>{registryMessage}</span>}
                        {registries.map((item) => <span key={item.id}>{item.name} — {item.registry_url} — {item.username}</span>)}
                    </form>
                </div>

                {/* PERSONAL SETTINGS */}
                <div className="settings_group">
                    <h2 className="title_icon">
                        <UserPen size={45} />
                        Personal settings
                    </h2>

                    <form className="input_icon">
                    </form>
                </div>

                {/* SERVER SETTINGS */}
                <div className="settings_group">
                    <h2 className="title_icon">
                        <ServerCog size={45} />
                        Server settings
                    </h2>

                    <form className="input_icon">

                        {settingsServer.map((setting) => {

                            const label = setting.settings
                                .split("_")
                                .join(" ");

                            return (
                                <div className={`group ${setting.type}`} key={setting.id}>

                                    <label htmlFor={setting.settings}>
                                        {label}
                                    </label>

                                    {/* INPUT */}
                                    {setting.type === "input" && (
                                        <input
                                            id={setting.settings}
                                            name={setting.settings}
                                            type="text"
                                            value={settings[setting.settings]?.[0] ?? ""}
                                            onChange={(e) =>
                                                handleSettingChange(
                                                    setting.settings,
                                                    [e.target.value]
                                                )
                                            }
                                        />
                                    )}
                                    {/* TOGGLE */}
                                    {setting.type === "toggle" && (
                                        <Toggle_By_StackAlex
                                            value={settings[setting.settings]?.[0] === "true"}
                                            colorEnable="#8b5cf6"
                                            colorDisable="#444"
                                            onChange={(value) =>
                                                handleSettingChange(
                                                    setting.settings,
                                                    [value ? "true" : "false"]
                                                )
                                            }
                                        />
                                    )}
                                    {setting.type === "multi_select" && (
                                        <ListSelect_By_StackAlex
                                            list={setting.options ?? []}
                                            MultiSelect={true}
                                            value={settings[setting.settings] ?? []}
                                            onChange={(value) =>
                                                handleSettingChange(
                                                    setting.settings,
                                                    value
                                                )
                                            }
                                        />
                                    )}

                                    {setting.type === "one_select" && (
                                        <ListSelect_By_StackAlex
                                            list={setting.options ?? []}
                                            itemOptions="value"
                                            itemName="label"
                                            MultiSelect={false}
                                            value={settings[setting.settings] ?? []}
                                            onChange={(value) =>
                                                handleSettingChange(
                                                    setting.settings,
                                                    Array.isArray(value)
                                                        ? value.map(String)
                                                        : [String(value)]
                                                )
                                            }
                                        />
                                    )}
                                </div>
                            );
                        })}
                        <button
                            type="button"
                            className="btn_icon"
                            onClick={() => SaveServerSettings(settings)}
                        >
                            <Save size={18} />
                            Save
                        </button>
                    </form>
                </div>

            </div>
        </section>
    );
}

import { api } from "../api/api";

export const getSettings = () => {
    return api.get(`/dashboard/settings`);
};

export const SaveSettings = (type: string, data: Record<string, string[]>) => {
    return api.post("/dashboard/settings/save", {
        type,
        data,
    });
};

export const getDockerRegistries = () => api.get('/docker/registries');
export const connectDockerRegistry = (data: unknown) => api.post('/docker/registries', data);
export const deleteDockerRegistry = (id: number) => api.delete(`/docker/registries/${id}`);

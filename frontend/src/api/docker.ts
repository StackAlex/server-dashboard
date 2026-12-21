import axios from "axios";
import { api } from "./api";

export const allContainers = () => {
    return api.get(`/docker/containers`);
};

export const createContainer = (data: unknown) => api.post(`/docker/containers`, data);
export const deleteContainer = (id: number) => api.delete(`/docker/containers/${id}`);
export const containerAction = (id: number, action: string) => api.post(`/docker/containers/${id}/${action}`);
export const updateContainer = (id: number, data: unknown) => api.put(`/docker/containers/${id}`, data);
export const allImages = () => api.get('/docker/images');
export const pullImage = (data: unknown) => api.post('/docker/images/pull', data);

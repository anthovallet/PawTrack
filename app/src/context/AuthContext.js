import { createContext, useContext } from 'react'

/**
 * Le contexte et son hook vivent hors du fichier du composant AuthProvider : un
 * fichier qui n'exporte que des composants garde le rechargement à chaud de Vite
 * (Fast Refresh).
 */
export const AuthContext = createContext(null)

export function useAuth() {
  return useContext(AuthContext)
}

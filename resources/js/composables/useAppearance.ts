// Mode gelap dimatikan untuk UAS (design.md §3.6): palet "Rak dan Nota"
// belum diuji kontrasnya di latar gelap. Fungsi ini memastikan kelas `dark`
// tidak pernah terpasang, walau browser/OS memakai tema gelap.
export function initializeTheme() {
    document.documentElement.classList.remove('dark');
    localStorage.removeItem('appearance');
}

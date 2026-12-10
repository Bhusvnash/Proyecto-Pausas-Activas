namespace PausasActivas.Presentacion;

internal interface IPresentadorPausa
{
    event EventHandler? PosponerSolicitado;
    event EventHandler? SaltarSolicitado;
    event EventHandler? TermineSolicitado;

    bool EstaAbierta { get; }
    bool RetenerFoco { get; set; }

    void MostrarSecuencia(
        IReadOnlyList<Image> imagenes,
        int posposicionesRestantes,
        int saltosRestantesDia,
        int duracionSegundos,
        int segundosPorImagen = 60);

    void ActualizarLimitesEnVivo(int saltosRestantesDia);
    void Cerrar();
}

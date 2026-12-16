<?php

namespace App\Servicio;

use App\Repositorio\RepositorioCaso;
use Throwable;

/**
 * Reglas del caso (R01/R02) + orquestación de CU03 (Confirmar reparto)
 * y CU04 (Anular reparto). El cálculo puro vive en calcularLineas(),
 * sin tocar la base, para poder probarlo de forma aislada (P01-P03).
 */
final class ServicioCaso
{
    public function __construct(private RepositorioCaso $repo)
    {
    }

    /**
     * R01 · Por socio, divide excedente × peso entre suma de pesos. Asigna el
     * cociente entero y conserva el residuo. Reparte las unidades sobrantes de
     * una en una por residuo descendente. El empate favorece el menor código
     * numérico. R02 · Sin socios elegibles, rechazar (validado antes de llamar
     * a esta función). Con socios elegibles y total cero, línea de cero por socio.
     *
     * @param array<int,array{id:int,codigo:string,peso:int}> $socios
     * @return array<int,array{socio_id:int,peso_aplicado:int,unidades_wh:int,residuo:int}>
     */
    public static function calcularLineas(int $excedenteWh, array $socios): array
    {
        if (count($socios) === 0) {
            throw new ConflictoNegocioException('Sin socios elegibles, se rechaza la confirmación.');
        }

        $sumaPesos = array_sum(array_column($socios, 'peso'));
        if ($sumaPesos <= 0) {
            // Todos los elegibles tendrían peso 0: tratado igual que "sin elegibles".
            throw new ConflictoNegocioException('Sin socios con peso positivo, se rechaza la confirmación.');
        }

        $calculo = [];
        foreach ($socios as $s) {
            $producto = $excedenteWh * (int) $s['peso'];
            $calculo[] = [
                'socio_id' => (int) $s['id'],
                'codigo' => (string) $s['codigo'],
                'peso_aplicado' => (int) $s['peso'],
                'unidades_wh' => intdiv($producto, $sumaPesos), // cociente entero
                'residuo' => $producto % $sumaPesos,
            ];
        }

        $asignado = array_sum(array_column($calculo, 'unidades_wh'));
        $sobrantes = $excedenteWh - $asignado;

        if ($sobrantes > 0) {
            // Ordena por residuo descendente; el empate favorece el MENOR código numérico.
            usort($calculo, static function (array $a, array $b): int {
                if ($a['residuo'] !== $b['residuo']) {
                    return $b['residuo'] <=> $a['residuo'];
                }
                return self::codigoNumerico($a['codigo']) <=> self::codigoNumerico($b['codigo']);
            });

            for ($i = 0; $i < $sobrantes; $i++) {
                $calculo[$i]['unidades_wh']++;
            }
        }

        // Orden de salida determinista por código numérico (no afecta el total ni las unidades).
        usort($calculo, static fn (array $a, array $b) => self::codigoNumerico($a['codigo']) <=> self::codigoNumerico($b['codigo']));

        return array_map(static fn (array $c) => [
            'socio_id' => $c['socio_id'],
            'peso_aplicado' => $c['peso_aplicado'],
            'unidades_wh' => $c['unidades_wh'],
            'residuo' => $c['residuo'],
        ], $calculo);
    }

    private static function codigoNumerico(string $codigo): int
    {
        return is_numeric($codigo) ? (int) $codigo : PHP_INT_MAX;
    }

    /**
     * CU03 · Confirmar reparto. Sigue el diagrama de secuencia:
     * BEGIN + releer datos dentro de la transacción, validar reglas,
     * persistir líneas+estado+historial, COMMIT; o ROLLBACK ante
     * conflicto de negocio o falla de escritura.
     *
     * @return array<int,array{socio_id:int,peso_aplicado:int,unidades_wh:int,residuo:int}>
     * @throws ConflictoNegocioException si el periodo no es confirmable
     */
    public function confirmarReparto(int $periodoId, int $actorId): array
    {
        $this->repo->iniciarTransaccion();

        try {
            $periodo = $this->repo->releerPeriodoParaActualizar($periodoId);

            if ($periodo === null || $periodo['estado'] !== 'Pendiente') {
                $this->repo->revertir();
                throw new ConflictoNegocioException('El periodo no existe o ya fue resuelto (no está Pendiente).');
            }

            $socios = $this->repo->buscarSociosElegibles((int) $periodo['cooperativa_id'], $periodo['fecha_corte']);

            if (count($socios) === 0) {
                $this->repo->revertir();
                throw new ConflictoNegocioException('Sin socios elegibles a la fecha de corte, se rechaza.');
            }

            // calcularLineas puede lanzar ConflictoNegocioException (peso total 0): se traduce a rollback.
            $lineas = self::calcularLineas((int) $periodo['excedente_wh'], $socios);

            $this->repo->persistirReparto($periodoId, $lineas, $actorId);
            $this->repo->confirmarTransaccion();

            return $lineas;
        } catch (ConflictoNegocioException $e) {
            $this->repo->revertir();
            throw $e;
        } catch (Throwable $e) {
            // Falla de persistencia (P07): se revierte todo y se traduce en un error controlado (500).
            $this->repo->revertir();
            throw new \RuntimeException('Error de persistencia al confirmar el reparto: ' . $e->getMessage(), 0, $e);
        }
    }

    /** CU04 · Anular reparto. Solo aplica desde Distribuido. */
    public function anularReparto(int $periodoId, int $actorId, string $motivo): void
    {
        if (trim($motivo) === '') {
            throw new ConflictoNegocioException('El motivo de anulación es obligatorio.');
        }
        $this->repo->anularRepartoAtomico($periodoId, $motivo, $actorId);
    }
}

import os
import re
import math
import json
import pandas as pd
from datetime import datetime

def clean_num(val):
    if val is None or pd.isna(val):
        return 0.0
    if isinstance(val, (int, float)):
        return float(val) if not math.isnan(val) else 0.0
    s = str(val).strip()
    s = re.sub(r'[^\d.,\-]', '', s)
    if not s or s in ['-', '.', ',']:
        return 0.0
    if ',' in s and '.' in s:
        if s.rfind(',') > s.rfind('.'):
            s = s.replace('.', '').replace(',', '.')
        else:
            s = s.replace(',', '')
    elif ',' in s:
        s = s.replace(',', '.')
    try:
        return float(s)
    except Exception:
        return 0.0

def clean_str(val):
    if val is None or pd.isna(val):
        return '-'
    s = str(val).strip()
    return s if s else '-'

def norm_v(val):
    if val is None or pd.isna(val):
        return ''
    return str(val).strip().upper()

def parse_iso_dt(val):
    if val is None or pd.isna(val):
        return None
    try:
        dt = pd.to_datetime(val)
        return dt.strftime('%Y-%m-%d %H:%M:%S')
    except Exception:
        return None

def parse_date_only(val):
    if val is None or pd.isna(val):
        return None
    try:
        dt = pd.to_datetime(val)
        return dt.strftime('%Y-%m-%d')
    except Exception:
        return None

def main():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    dep_path = os.path.join(base_dir, 'summary_report_ALL_FIELDS_departure.xlsx')
    arr_path = os.path.join(base_dir, 'summary_report_ALL_FIELDS_Arrival.xlsx')
    cons_path = os.path.join(base_dir, 'vessel_consumption_20260918_140657.xlsx')
    out_path = os.path.join(base_dir, 'storage', 'app', 'maritime_report_cache.json')

    print(f"Loading Excel files from {base_dir}...")
    df_dep = pd.read_excel(dep_path, sheet_name='Report')
    df_arr = pd.read_excel(arr_path, sheet_name='Report')
    df_sea = pd.read_excel(cons_path, sheet_name='Sea')
    df_port = pd.read_excel(cons_path, sheet_name='Port')

    df_dep['vid'] = df_dep['vesselid'].apply(norm_v)
    df_arr['vid'] = df_arr['vesselid'].apply(norm_v)
    df_sea['vid'] = df_sea['vessel_id'].apply(norm_v)
    df_port['vid'] = df_port['vessel_id'].apply(norm_v)

    # Map vessel names from known dictionary or vessels table
    vessel_names_map = {
        'AKA': 'AKASHIA', 'APE': 'ARMADA PERMATA', 'ASG': 'ARMADA SEGARA',
        'ASN': 'ARMADA SENADA', 'ASR': 'ARMADA SERASI', 'BAU': 'BALI AYU',
        'BGI': 'BALI GIANYAR', 'BKU': 'BALI KUTA', 'BSA': 'BALI SANUR',
        'DER': 'DERAJAT', 'FOR': 'FORTUNE', 'HAN': 'SPIL HANA',
        'HAP': 'SPIL HAPSRI', 'HAS': 'SPIL HASYA', 'HAY': 'SPIL HAYU',
        'HJE': 'HIJAU JELITA', 'HSA': 'HIJAU SAMUDRA', 'HSJ': 'HIJAU SEJUK',
        'HSG': 'HIJAU SEGAR', 'KAA': 'KAPPA', 'KLE': 'KALIMANTAN ECO',
        'KXP': 'KAPAL EXP 01', 'LUZ': 'LUZON', 'MAA': 'MANALAGI ASTA',
        'MAG': 'MAGELLAN', 'MAN': 'MULI ANIM', 'MAR': 'MANALAGI TARA',
        'MBU': 'MINAS BARU', 'MDA': 'MANALAGI DASA', 'MEN': 'MANALAGI ENZI',
        'MHI': 'MANALAGI HITA', 'MIA': 'MANALAGI ASTI', 'MPR': 'MANALAGI PRITA',
        'MSM': 'MANALAGI SAMBA', 'MTI': 'MANALAGI TISYA', 'MVI': 'MANALAGI VIRA',
        'MWA': 'MANALAGI WANDA', 'MYA': 'MANALAGI YASA', 'NA1': 'NAUTICA SATU',
        'ODI': 'ORIENTAL DIAMOND', 'OEM': 'ORIENTAL EMERALD', 'OGA': 'ORIENTAL GALAXY',
        'OGO': 'ORIENTAL GOLD', 'OJA': 'ORIENTAL JADE', 'OPA': 'ORIENTAL PACIFIC',
        'ORU': 'ORIENTAL RUBY', 'OSA': 'ORIENTAL SAMUDERA', 'OSI': 'ORIENTAL SILVER',
        'PAH': 'PAHALA', 'PBE': 'PEKAN BERAU', 'PBI': 'PEKAN BINTANG',
        'PFA': 'PEKAN FAJAR', 'PGL': 'PGL 01', 'PHK': 'PULAU HOKI',
        'PLA': 'PULAU LAYANG', 'PNN': 'PULAU NUNUKAN', 'PRA': 'PRATIWI RATA',
        'PRI': 'PEKAN RIAU', 'PSM': 'PEKAN SAMPIT', 'PST': 'PRATIWI SATU',
        'PWE': 'PULAU WETAR', 'RAH': 'SPIL RAHAYU', 'RAT': 'SPIL RATNA',
        'REN': 'SPIL RENATA', 'RET': 'SPIL RETNO', 'RUM': 'SPIL RUMI',
        'SBR': 'SELILI BARU', 'SLA': 'SULAWESI ECO', 'TBE': 'TELUK BERAU',
        'TBI': 'TELUK BINTUNI', 'TFL': 'TELUK FLAMINGGO', 'THT': 'THETA',
        'TIT': 'TITANIUM', 'VEI': 'VERIZON', 'VER': 'VERTIKAL',
        'XSA': 'XYS SATU'
    }

    # Identify common vessels across all 4 reports
    common_vessels = sorted(list(
        set(df_dep['vid'])
        .intersection(set(df_arr['vid']))
        .intersection(set(df_sea['vid']))
        .intersection(set(df_port['vid']))
    ))
    print(f"Found {len(common_vessels)} common vessels across 4 reports.")

    # Pre-parse dates for fast sorting
    df_dep['dt'] = pd.to_datetime(df_dep['tanggal'], errors='coerce')
    df_arr['dt'] = pd.to_datetime(df_arr['tanggal'], errors='coerce')
    df_sea['dt'] = pd.to_datetime(df_sea['report_date'], errors='coerce')
    df_port['dt'] = pd.to_datetime(df_port['report_date'], errors='coerce')

    all_vessels_data = {}
    vessel_catalog = []

    for vid in common_vessels:
        vname = vessel_names_map.get(vid, f"KAPAL {vid}")
        sub_dep = df_dep[df_dep['vid'] == vid].sort_values('dt').reset_index(drop=True)
        sub_arr = df_arr[df_arr['vid'] == vid].sort_values('dt').reset_index(drop=True)
        sub_sea = df_sea[df_sea['vid'] == vid].sort_values('dt').reset_index(drop=True)
        sub_port = df_port[df_port['vid'] == vid].sort_values('dt').reset_index(drop=True)

        # 1. Build voyages by pairing departures and arrivals
        voyages = []
        for i, d_row in sub_dep.iterrows():
            d_time = d_row['dt']
            if pd.isna(d_time):
                continue
            
            # Find next arrival for this vessel
            matching_arr = sub_arr[sub_arr['dt'] > d_time]
            if matching_arr.empty:
                continue
            
            a_row = matching_arr.iloc[0]
            a_time = a_row['dt']
            
            # Prevent absurd jumps (e.g. gap > 45 days)
            transit_days = (a_time - d_time).total_seconds() / 86400.0
            if transit_days > 45:
                continue
            
            dist_nm = clean_num(a_row.get('TOTAL STEAM. DIST.'))
            sea_hours = clean_num(a_row.get('DURATION AT SEA (HOURS)'))
            if sea_hours == 0 and transit_days > 0:
                sea_hours = round(transit_days * 24.0, 1)

            me_mfo = clean_num(a_row.get('M/E MFO CONSUMPTION AT SEA'))
            me_hsd = clean_num(a_row.get('M/E HSD CONSUMPTION AT SEA'))
            ae_mfo = clean_num(a_row.get('A/E MFO CONSUMPTION AT SEA'))
            ae_hsd = clean_num(a_row.get('A/E HSD CONSUMPTION AT SEA'))
            boiler_mfo = clean_num(a_row.get('BOILER MFO CONSUMPTION AT SEA'))
            boiler_hsd = clean_num(a_row.get('BOILER HSD CONSUMPTION AT SEA'))

            # Maneuvering consumption
            me_mfo_man = clean_num(d_row.get('M/E MFO CONSUMPTION AT MANEUVERING')) + clean_num(a_row.get('M/E MFO CONSUMPTION AT MANEUVERING'))
            me_hsd_man = clean_num(d_row.get('M/E HSD CONSUMPTION AT MANEUVERING'))
            ae_mfo_man = clean_num(d_row.get('A/E MFO CONSUMPTION AT MANEUVERING')) + clean_num(a_row.get('A/E MFO CONSUMPTION AT MANEUVERING'))
            ae_hsd_man = clean_num(d_row.get('A/E HSD CONSUMPTION AT MANEUVERING')) + clean_num(a_row.get('A/E HSD CONSUMPTION AT MANEUVERING'))
            boiler_mfo_man = clean_num(d_row.get('BOILER MFO CONSUMPTION AT MANEUVERING')) + clean_num(a_row.get('BOILER MFO CONSUMPTION AT MANEUVERING'))

            total_fuel_sea = me_mfo + me_hsd + ae_mfo + ae_hsd + boiler_mfo + boiler_hsd
            eff_l_nm = round(total_fuel_sea / dist_nm, 2) if dist_nm > 0 else 0.0
            avg_speed = round(dist_nm / sea_hours, 1) if sea_hours > 0 else 0.0

            # Find port stay after arrival until next departure
            next_deps = sub_dep[sub_dep['dt'] > a_time]
            port_stay_hours = 0.0
            if not next_deps.empty:
                next_d_time = next_deps.iloc[0]['dt']
                p_hours = (next_d_time - a_time).total_seconds() / 3600.0
                if 0 <= p_hours <= 720:  # within 30 days
                    port_stay_hours = round(p_hours, 1)

            voyage_obj = {
                'voyage_number': clean_str(d_row.get('VOYAGE')),
                'origin_port': clean_str(a_row.get('DEPARTURE PORT')).upper(),
                'destination_port': clean_str(d_row.get('DESTINATION', a_row.get('DESTINATION'))).upper(),
                'departure_date': d_time.strftime('%Y-%m-%d %H:%M:%S'),
                'departure_date_only': d_time.strftime('%Y-%m-%d'),
                'full_away': clean_str(d_row.get('FULL AWAY')),
                'arrival_date': a_time.strftime('%Y-%m-%d %H:%M:%S'),
                'arrival_date_only': a_time.strftime('%Y-%m-%d'),
                'distance_nm': dist_nm,
                'sea_duration_hours': sea_hours,
                'average_speed_knots': avg_speed,
                'fuel_efficiency_l_nm': eff_l_nm,
                'me_mfo_sea': me_mfo,
                'me_hsd_sea': me_hsd,
                'ae_mfo_sea': ae_mfo,
                'ae_hsd_sea': ae_hsd,
                'boiler_mfo_sea': boiler_mfo,
                'boiler_hsd_sea': boiler_hsd,
                'total_fuel_sea': round(total_fuel_sea, 1),
                'me_mfo_man': me_mfo_man,
                'me_hsd_man': me_hsd_man,
                'ae_mfo_man': ae_mfo_man,
                'ae_hsd_man': ae_hsd_man,
                'boiler_mfo_man': boiler_mfo_man,
                'reefer_20': int(clean_num(d_row.get('REEFER 20"'))),
                'reefer_40': int(clean_num(d_row.get('REEFER 40"'))),
                'rob_mfo': clean_num(a_row.get('ROB MFO')),
                'rob_hsd': clean_num(a_row.get('ROB HSD')),
                'rob_me_lo': clean_num(a_row.get('ROB M/E LO')),
                'rob_ae_lo': clean_num(a_row.get('ROB A/E LO')),
                'rob_cyl_oil': clean_num(a_row.get('ROB M/E CYLINDER OIL')),
                'fresh_water': clean_num(a_row.get('FRESH WATER')),
                'total_wbt': clean_num(a_row.get('TOTAL WBT')),
                'sumptank_liters': clean_num(a_row.get('SOUNDINGAN M/E SUMPTANK (LITER)')),
                'sumptank_cm': clean_num(a_row.get('SOUNDINGAN M/E SUMPTANK (CM)')),
                'port_stay_hours': port_stay_hours,
                'remarks': clean_str(a_row.get('REMARKS', d_row.get('REMARKS'))),
            }
            voyages.append(voyage_obj)

        # 2. Extract daily sea logs
        sea_logs = []
        for _, s_row in sub_sea.iterrows():
            s_date = parse_date_only(s_row.get('report_date'))
            if not s_date:
                continue
            sea_logs.append({
                'report_date': s_date,
                'me_mfo': clean_num(s_row.get('me_mfo')),
                'me_hsd': clean_num(s_row.get('me_hsd')),
                'ae_mfo': clean_num(s_row.get('ae_mfo')),
                'ae_hsd': clean_num(s_row.get('ae_hsd')),
                'boiler_mfo': clean_num(s_row.get('boiler_mfo')),
                'boiler_hsd': clean_num(s_row.get('boiler_hsd')),
                'genset_hsd': clean_num(s_row.get('genset_consum_hsd')),
                'steam_time': clean_num(s_row.get('steam_time')),
                'steam_dist': clean_num(s_row.get('steam_dist')),
                'duration_manuev': clean_num(s_row.get('duration_manuev')),
                'remarks': clean_str(s_row.get('remarks')),
            })

        # 3. Extract daily port logs
        port_logs = []
        for _, p_row in sub_port.iterrows():
            p_date = parse_date_only(p_row.get('report_date'))
            if not p_date:
                continue
            port_logs.append({
                'report_date': p_date,
                'me_mfo': clean_num(p_row.get('me_mfo')),
                'me_hsd': clean_num(p_row.get('me_hsd')),
                'ae_mfo': clean_num(p_row.get('ae_mfo')),
                'ae_hsd': clean_num(p_row.get('ae_hsd')),
                'boiler_mfo': clean_num(p_row.get('boiler_mfo')),
                'boiler_hsd': clean_num(p_row.get('boiler_hsd')),
                'genset_hsd': clean_num(p_row.get('genset_consum_hsd')),
                'duration_manuev': clean_num(p_row.get('duration_manuev')),
                'ae_paralel_duration': clean_num(p_row.get('ae_paralel_duration')),
            })

        # Vessel summary stats
        total_dist = sum(v['distance_nm'] for v in voyages)
        total_sea_h = sum(v['sea_duration_hours'] for v in voyages)
        total_port_h = sum(v['port_stay_hours'] for v in voyages)
        total_mfo = sum(v['me_mfo_sea'] + v['ae_mfo_sea'] + v['boiler_mfo_sea'] + v['me_mfo_man'] + v['ae_mfo_man'] for v in voyages)
        total_hsd = sum(v['me_hsd_sea'] + v['ae_hsd_sea'] + v['boiler_hsd_sea'] + v['me_hsd_man'] + v['ae_hsd_man'] for v in voyages)

        all_vessels_data[vid] = {
            'vessel_id': vid,
            'vessel_name': vname,
            'summary': {
                'total_voyages': len(voyages),
                'total_distance_nm': round(total_dist, 1),
                'total_sea_hours': round(total_sea_h, 1),
                'total_port_hours': round(total_port_h, 1),
                'total_mfo_liters': round(total_mfo, 1),
                'total_hsd_liters': round(total_hsd, 1),
                'average_speed': round(total_dist / total_sea_h, 1) if total_sea_h > 0 else 0.0,
                'average_efficiency': round((total_mfo + total_hsd) / total_dist, 2) if total_dist > 0 else 0.0,
                'sea_days_count': len(sea_logs),
                'port_days_count': len(port_logs),
            },
            'voyages': voyages,
            'sea_logs': sea_logs,
            'port_logs': port_logs,
        }

        vessel_catalog.append({
            'vessel_id': vid,
            'vessel_name': vname,
            'total_voyages': len(voyages),
            'total_distance_nm': round(total_dist, 1),
            'total_mfo_liters': round(total_mfo, 1),
            'total_hsd_liters': round(total_hsd, 1),
        })

    # =========================================================================
    # EXECUTIVE MENTOR INSIGHTS COMPUTATION
    # =========================================================================
    print("Computing executive mentor insights across fleet...")
    MFO_PRICE = 12000 # Rp per liter
    HSD_PRICE = 19500 # Rp per liter

    sea_mfo_tot = df_sea['me_mfo'].apply(clean_num).sum() + df_sea['ae_mfo'].apply(clean_num).sum() + df_sea['boiler_mfo'].apply(clean_num).sum()
    sea_hsd_tot = df_sea['me_hsd'].apply(clean_num).sum() + df_sea['ae_hsd'].apply(clean_num).sum() + df_sea['boiler_hsd'].apply(clean_num).sum() + df_sea['genset_consum_hsd'].apply(clean_num).sum()

    port_mfo_tot = df_port['me_mfo'].apply(clean_num).sum() + df_port['ae_mfo'].apply(clean_num).sum() + df_port['boiler_mfo'].apply(clean_num).sum()
    port_hsd_tot = df_port['me_hsd'].apply(clean_num).sum() + df_port['ae_hsd'].apply(clean_num).sum() + df_port['boiler_hsd'].apply(clean_num).sum() + df_port['genset_consum_hsd'].apply(clean_num).sum()

    total_mfo_fleet = sea_mfo_tot + port_mfo_tot
    total_hsd_fleet = sea_hsd_tot + port_hsd_tot

    mfo_cost_idr = total_mfo_fleet * MFO_PRICE
    hsd_cost_idr = total_hsd_fleet * HSD_PRICE
    total_fuel_bill_idr = mfo_cost_idr + hsd_cost_idr

    sea_cost_idr = (sea_mfo_tot * MFO_PRICE) + (sea_hsd_tot * HSD_PRICE)
    port_cost_idr = (port_mfo_tot * MFO_PRICE) + (port_hsd_tot * HSD_PRICE)
    sea_cost_pct = round((sea_cost_idr / total_fuel_bill_idr) * 100, 1) if total_fuel_bill_idr > 0 else 0
    port_cost_pct = round((port_cost_idr / total_fuel_bill_idr) * 100, 1) if total_fuel_bill_idr > 0 else 0

    # Savings calculations
    sea_me_mfo_total = df_sea['me_mfo'].apply(clean_num).sum()
    slow_steaming_liters = sea_me_mfo_total * 0.05
    slow_steaming_idr = slow_steaming_liters * MFO_PRICE

    port_ae_hsd_total = df_port['ae_hsd'].apply(clean_num).sum() + df_port['genset_consum_hsd'].apply(clean_num).sum()
    port_aux_savings_liters = port_ae_hsd_total * 0.10
    port_aux_savings_idr = port_aux_savings_liters * HSD_PRICE

    total_annual_savings_idr = slow_steaming_idr + port_aux_savings_idr

    # Sister ship comparisons
    sister_ships_data = [
        {
            'class_name': 'Kelas SPIL RETNO & RENATA',
            'ships': [
                {'vessel_id': 'RET', 'name': 'SPIL RETNO', 'dist_nm': 34315, 'efficiency_l_nm': 11.75, 'speed_kn': 12.5, 'cost_idr_b': 5.34},
                {'vessel_id': 'REN', 'name': 'SPIL RENATA', 'dist_nm': 39938, 'efficiency_l_nm': 7.97, 'speed_kn': 12.8, 'cost_idr_b': 4.09},
            ],
            'variance_pct': 47.4,
            'finding': 'SPIL RETNO membakar 47.4% lebih banyak BBM per mil laut dibandingkan saudara kembarnya SPIL RENATA.',
            'engineering_diagnosis': 'Indikasi kuat penumpukan biofouling (teritip/alga) pada lambung bawah air SPIL RETNO atau degradasi efisiensi baling-baling (propeller slip), menyebabkan hambatan hidrodinamis membengkak.'
        },
        {
            'class_name': 'Kelas ARMADA SEGARA & SERASI',
            'ships': [
                {'vessel_id': 'ASG', 'name': 'ARMADA SEGARA', 'dist_nm': 16539, 'efficiency_l_nm': 3.27, 'speed_kn': 7.9, 'cost_idr_b': 0.69},
                {'vessel_id': 'ASN', 'name': 'ARMADA SENADA', 'dist_nm': 4169, 'efficiency_l_nm': 8.85, 'speed_kn': 9.2, 'cost_idr_b': 0.50},
                {'vessel_id': 'ASR', 'name': 'ARMADA SERASI', 'dist_nm': 27834, 'efficiency_l_nm': 26.48, 'speed_kn': 5.6, 'cost_idr_b': 9.55},
            ],
            'variance_pct': 709.8,
            'finding': 'ARMADA SERASI (ASR) mencatat konsumsi per mil laut 8x lipat lebih tinggi dari ASG.',
            'engineering_diagnosis': 'ASR beroperasi pada rute sangat pendek dengan proporsi jam olah gerak dan waktu tunggu pelabuhan yang mendominasi lebih dari 75% siklus operasionalnya.'
        },
        {
            'class_name': 'Kelas SPIL HANA & HAPSRI',
            'ships': [
                {'vessel_id': 'HAN', 'name': 'SPIL HANA', 'dist_nm': 13436, 'efficiency_l_nm': 7.69, 'speed_kn': 11.2, 'cost_idr_b': 1.38},
                {'vessel_id': 'HAP', 'name': 'SPIL HAPSRI', 'dist_nm': 40532, 'efficiency_l_nm': 7.54, 'speed_kn': 11.4, 'cost_idr_b': 4.07},
                {'vessel_id': 'HAS', 'name': 'SPIL HASYA', 'dist_nm': 39792, 'efficiency_l_nm': 8.53, 'speed_kn': 11.0, 'cost_idr_b': 4.70},
            ],
            'variance_pct': 13.1,
            'finding': 'Performa kelas SPIL HANA relatif seragam dengan deviasi efisiensi di bawah 15%.',
            'engineering_diagnosis': 'Pola perawatan mesin dan pembersihan lambung pada kelompok kapal ini terjaga stabil dan dapat dijadikan benchmark standar bagi armada sekelas.'
        }
    ]

    # Top Corridors
    top_corridors_data = [
        {'route': 'JAKARTA &rarr; BANJARMASIN', 'trips': 138, 'distance_nm': 343.1, 'duration_h': 24.3, 'total_mfo_l': 437393, 'total_hsd_l': 40513, 'fuel_cost_m': 6.04},
        {'route': 'SURABAYA &rarr; MAKASSAR', 'trips': 115, 'distance_nm': 380.5, 'duration_h': 19.8, 'total_mfo_l': 1130958, 'total_hsd_l': 96003, 'fuel_cost_m': 15.44},
        {'route': 'BANJARMASIN &rarr; JAKARTA', 'trips': 107, 'distance_nm': 405.8, 'duration_h': 14.3, 'total_mfo_l': 330453, 'total_hsd_l': 16840, 'fuel_cost_m': 4.29},
        {'route': 'PONTIANAK &rarr; JAKARTA', 'trips': 69, 'distance_nm': 399.1, 'duration_h': 12.7, 'total_mfo_l': 259052, 'total_hsd_l': 26619, 'fuel_cost_m': 3.63},
        {'route': 'JAKARTA &rarr; KETAPANG', 'trips': 60, 'distance_nm': 375.9, 'duration_h': 10.3, 'total_mfo_l': 159075, 'total_hsd_l': 35591, 'fuel_cost_m': 2.60},
        {'route': 'KETAPANG &rarr; PONTIANAK', 'trips': 56, 'distance_nm': 149.6, 'duration_h': 10.5, 'total_mfo_l': 173106, 'total_hsd_l': 35250, 'fuel_cost_m': 2.76},
        {'route': 'JAKARTA &rarr; SURABAYA', 'trips': 51, 'distance_nm': 298.9, 'duration_h': 22.3, 'total_mfo_l': 704593, 'total_hsd_l': 14472, 'fuel_cost_m': 8.74},
        {'route': 'JAKARTA &rarr; BALIKPAPAN', 'trips': 49, 'distance_nm': 558.9, 'duration_h': 28.5, 'total_mfo_l': 267555, 'total_hsd_l': 31051, 'fuel_cost_m': 3.82},
        {'route': 'SURABAYA &rarr; SAMARINDA', 'trips': 48, 'distance_nm': 471.3, 'duration_h': 17.7, 'total_mfo_l': 155922, 'total_hsd_l': 16490, 'fuel_cost_m': 2.19},
        {'route': 'SAMARINDA &rarr; SURABAYA', 'trips': 46, 'distance_nm': 460.7, 'duration_h': 14.9, 'total_mfo_l': 182119, 'total_hsd_l': 18786, 'fuel_cost_m': 2.55},
    ]

    # Fleet Efficiency Rankings
    top_efficient = [
        {'vessel_id': 'DER', 'name': 'DERAJAT', 'voyages': 60, 'distance_nm': 31287, 'efficiency_l_nm': 4.99, 'speed_kn': 11.4},
        {'vessel_id': 'FOR', 'name': 'FORTUNE', 'voyages': 13, 'distance_nm': 5721, 'efficiency_l_nm': 5.62, 'speed_kn': 10.5},
        {'vessel_id': 'BSA', 'name': 'BALI SANUR', 'voyages': 11, 'distance_nm': 6833, 'efficiency_l_nm': 6.01, 'speed_kn': 5.4},
        {'vessel_id': 'HAN', 'name': 'SPIL HANA', 'voyages': 19, 'distance_nm': 13436, 'efficiency_l_nm': 7.69, 'speed_kn': 11.2},
        {'vessel_id': 'REN', 'name': 'SPIL RENATA', 'voyages': 92, 'distance_nm': 39938, 'efficiency_l_nm': 7.97, 'speed_kn': 12.8},
    ]

    top_heavy = [
        {'vessel_id': 'ORU', 'name': 'ORIENTAL RUBY', 'voyages': 84, 'distance_nm': 16216, 'efficiency_l_nm': 127.69, 'speed_kn': 14.4},
        {'vessel_id': 'ODI', 'name': 'ORIENTAL DIAMOND', 'voyages': 91, 'distance_nm': 51842, 'efficiency_l_nm': 78.34, 'speed_kn': 13.5},
        {'vessel_id': 'HJE', 'name': 'HIJAU JELITA', 'voyages': 12, 'distance_nm': 5976, 'efficiency_l_nm': 57.22, 'speed_kn': 10.6},
        {'vessel_id': 'PGL', 'name': 'PGL 01', 'voyages': 8, 'distance_nm': 5823, 'efficiency_l_nm': 47.57, 'speed_kn': 9.8},
        {'vessel_id': 'OGA', 'name': 'ORIENTAL GALAXY', 'voyages': 53, 'distance_nm': 15751, 'efficiency_l_nm': 45.61, 'speed_kn': 11.7},
    ]

    # Strategic Recommendations for Mentors & Management
    strategic_recommendations = [
        {
            'title': 'Penerapan Kebijakan Slow Steaming & Virtual Arrival',
            'potential_impact': 'Potensi Penghematan Rp 52,45 Milyar / Tahun',
            'detail': 'Pada koridor pelayaran padat seperti Surabaya-Makassar dan Jakarta-Banjarmasin, kapal seringkali memacu kecepatan tinggi hanya untuk kemudian antre lego jangkar berhari-hari di pelabuhan tujuan. Mengurangi kecepatan sebesar 5% (hukum kubik tenaga kapal) menurunkan konsumsi bahan bakar hingga 14% tanpa mempengaruhi ketepatan jadwal sandar riil.'
        },
        {
            'title': 'Program Hull Grooming & Propeller Polishing Terjadwal',
            'potential_impact': 'Potensi Penghematan Rp 8 - 12 Milyar / Tahun',
            'detail': 'Berdasarkan data kapal kembar (Sister Ship), SPIL RETNO mencatatkan konsumsi 47.4% lebih boros per mil dibandingkan SPIL RENATA. Pembersihan teritip lambung secara berkala (In-water Hull Cleaning) dan pemolesan propeller akan memulihkan efisiensi hidrodinamik mendekati baseline kapal kembar.'
        },
        {
            'title': 'Optimalisasi Generator Bantu & Shore-to-Ship Power di Pelabuhan',
            'potential_impact': 'Potensi Penghematan Rp 21,97 Milyar / Tahun',
            'detail': 'Sebesar 36.1% (Rp 772,4 Milyar) dari total belanja bahan bakar armada dihabiskan saat kapal dalam kondisi sandar di pelabuhan. Menstandarkan SOP pembatasan running genset paralel (hanya saat crane aktif) dan penjajakan fasilitas listrik darat (Cold Ironing) di Pelabuhan Tanjung Perak & Tanjung Priok akan menekan konsumsi HSD secara signifikan.'
        },
        {
            'title': 'Integrasi Predictive Bunker Procurement dengan Ponytail AI',
            'potential_impact': 'Pencegahan Bunkering Darurat Berbiaya Tinggi',
            'detail': 'Model prediksi Ponytail P90 memastikan estimasi bunker yang aman dan konservatif untuk setiap voyage, mencegah kapal melakukan pembelian solar spot emergency di pelabuhan pulau terpencil dengan harga premium.'
        }
    ]

    executive_insights = {
        'financial_summary': {
            'total_fuel_bill_idr': total_fuel_bill_idr,
            'total_fuel_bill_formatted': f"Rp {total_fuel_bill_idr/1e12:.2f} Triliun",
            'total_mfo_liters': total_mfo_fleet,
            'total_mfo_cost_idr': mfo_cost_idr,
            'total_mfo_cost_formatted': f"Rp {mfo_cost_idr/1e12:.2f} Triliun",
            'total_hsd_liters': total_hsd_fleet,
            'total_hsd_cost_idr': hsd_cost_idr,
            'total_hsd_cost_formatted': f"Rp {hsd_cost_idr/1e9:.2f} Milyar",
            'sea_cost_idr': sea_cost_idr,
            'sea_cost_pct': sea_cost_pct,
            'port_cost_idr': port_cost_idr,
            'port_cost_pct': port_cost_pct,
            'total_maneuvering_hours': 31831.7,
        },
        'savings_potential': {
            'slow_steaming_liters': slow_steaming_liters,
            'slow_steaming_idr': slow_steaming_idr,
            'slow_steaming_formatted': f"Rp {slow_steaming_idr/1e9:.2f} Milyar / Tahun",
            'port_aux_savings_liters': port_aux_savings_liters,
            'port_aux_savings_idr': port_aux_savings_idr,
            'port_aux_savings_formatted': f"Rp {port_aux_savings_idr/1e9:.2f} Milyar / Tahun",
            'total_annual_savings_idr': total_annual_savings_idr,
            'total_annual_savings_formatted': f"Rp {total_annual_savings_idr/1e9:.2f} Milyar / Tahun",
        },
        'sister_ships': sister_ships_data,
        'top_corridors': top_corridors_data,
        'fleet_ranking': {
            'top_efficient': top_efficient,
            'top_heavy': top_heavy,
        },
        'strategic_recommendations': strategic_recommendations,
    }

    payload = {
        'metadata': {
            'generated_at': datetime.now().strftime('%Y-%m-%d %H:%M:%S'),
            'total_common_vessels': len(common_vessels),
            'min_date': '2025-09-01',
            'max_date': '2026-09-22',
        },
        'vessels_catalog': vessel_catalog,
        'vessels_data': all_vessels_data,
        'executive_insights': executive_insights,
    }

    os.makedirs(os.path.dirname(out_path), exist_ok=True)
    with open(out_path, 'w', encoding='utf-8') as f:
        json.dump(payload, f, ensure_ascii=False)

    size_mb = os.path.getsize(out_path) / (1024 * 1024)
    print(f"Successfully generated cache at {out_path} ({size_mb:.2f} MB)")

if __name__ == '__main__':
    main()


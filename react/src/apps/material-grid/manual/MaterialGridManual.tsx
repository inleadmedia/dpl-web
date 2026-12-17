import * as React from "react";
import MaterialGrid, {
  MaterialGridItemProps
} from "../../../components/material-grid/MaterialGrid";
import { useText } from "../../../core/utils/text";
import { useConfig } from "../../../core/utils/config";

export type MaterialGridManualProps = {
  materials: MaterialGridItemProps[];
  title?: string;
  description?: string;
  useShowAllButton?: boolean;
};

const MaterialGridManual: React.FC<MaterialGridManualProps> = ({
  materials,
  title,
  description,
  useShowAllButton
}) => {
  const t = useText();
  const buttonText = t("buttonText");
  const config = useConfig();
  const buttonLink = config("showAllLinkConfig");

  return (
    <MaterialGrid
      title={title}
      description={description}
      materials={materials}
      useShowAllButton={useShowAllButton}
      initialMaximumDisplay={useShowAllButton ? undefined : materials.length}
      buttonText={buttonText}
      buttonLink={buttonLink}
    />
  );
};
export default MaterialGridManual;
